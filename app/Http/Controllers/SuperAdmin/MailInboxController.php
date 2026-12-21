<?php

namespace App\Http\Controllers\SuperAdmin;

use App\Http\Controllers\Controller;
use App\Mail\SuperAdminComposeMail;
use App\Models\Agent;
use App\Models\AuditLog;
use App\Models\User;
use App\Services\SuperAdminMail\ImapClientService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;
use Throwable;

class MailInboxController extends Controller
{
    public function __construct(
        protected ImapClientService $imap
    ) {}

    public function index(Request $request): View|JsonResponse
    {
        $folder = $this->normalizeFolder((string) $request->input('folder', 'inbox'));
        $page = max(1, (int) $request->input('page', 1));
        $search = trim((string) $request->input('search', ''));
        $filter = in_array($request->input('filter'), ['all', 'unread', 'starred'], true)
            ? (string) $request->input('filter')
            : 'all';
        $selectedUid = (int) $request->input('uid', 0);

        $mailboxAddress = (string) config('superadmin_mail.username', '');
        $fromName = (string) config('superadmin_mail.from.name', config('app.name', 'PAAMCOS'));
        $configured = $this->imap->isConfigured();

        $countsData = [
            'folders' => $this->emptyFolderCounts(),
            'quota' => null,
        ];
        $listing = [
            'folder' => $folder,
            'mailbox' => $this->imap->resolveMailbox($folder),
            'total' => 0,
            'page' => 1,
            'per_page' => (int) config('superadmin_mail.per_page', 25),
            'last_page' => 1,
            'messages' => [],
        ];
        $selectedMessage = null;
        $connectionError = null;

        if ($configured) {
            try {
                $countsData = $this->imap->getFolderCounts();
                $listing = $this->imap->listMessages($folder, $page, null, $search, $filter);

                if ($selectedUid > 0) {
                    $selectedMessage = $this->imap->getMessage($folder, $selectedUid, true);
                    // Refresh counts in case reading marked a message as seen.
                    $countsData = $this->imap->getFolderCounts();
                }
            } catch (Throwable $e) {
                Log::warning('Super Admin Mail IMAP connection error', [
                    'error' => $e->getMessage(),
                ]);
                $connectionError = $e->getMessage();
            }
        } else {
            $connectionError = 'Super Admin mailbox credentials are not configured.';
        }

        if ($request->expectsJson()) {
            return response()->json([
                'success' => $connectionError === null,
                'error' => $connectionError,
                'folders' => $countsData['folders'],
                'quota' => $countsData['quota'],
                'listing' => $listing,
                'selectedMessage' => $selectedMessage,
            ]);
        }

        return view('superadmin.mail.index', [
            'mailboxAddress' => $mailboxAddress,
            'fromName' => $fromName,
            'configured' => $configured,
            'connectionError' => $connectionError,
            'currentFolder' => $folder,
            'currentFilter' => $filter,
            'search' => $search,
            'folders' => $countsData['folders'],
            'quota' => $countsData['quota'],
            'listing' => $listing,
            'selectedMessage' => $selectedMessage,
        ]);
    }

    public function show(Request $request, string $folder, int $uid): View|JsonResponse|RedirectResponse
    {
        $folder = $this->normalizeFolder($folder);

        if (! $request->expectsJson()) {
            return redirect()->route('superadmin.mail.index', [
                'folder' => $folder,
                'uid' => $uid,
                'page' => $request->input('page', 1),
                'search' => $request->input('search', ''),
                'filter' => $request->input('filter', 'all'),
            ]);
        }

        try {
            $markSeen = ! $request->boolean('peek');
            $message = $this->imap->getMessage($folder, $uid, $markSeen);
            $countsData = $this->imap->getFolderCounts();

            return response()->json([
                'success' => true,
                'message' => $message,
                'folders' => $countsData['folders'],
                'quota' => $countsData['quota'],
            ]);
        } catch (Throwable $e) {
            return response()->json([
                'success' => false,
                'error' => $e->getMessage(),
            ], 422);
        }
    }

    public function downloadAttachment(string $folder, int $uid, int $index): Response
    {
        $folder = $this->normalizeFolder($folder);
        $attachment = $this->imap->getAttachment($folder, $uid, $index);

        $safeName = preg_replace('/[^A-Za-z0-9._\-@ ]+/', '_', $attachment['filename']) ?: 'attachment.bin';

        return response($attachment['content'], 200, [
            'Content-Type' => $attachment['mime_type'],
            'Content-Disposition' => 'attachment; filename="'.$safeName.'"',
            'Content-Length' => (string) strlen($attachment['content']),
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function send(Request $request): JsonResponse|RedirectResponse
    {
        $validated = $request->validate([
            'to' => ['required', 'string', 'max:2000'],
            'cc' => ['nullable', 'string', 'max:2000'],
            'bcc' => ['nullable', 'string', 'max:2000'],
            'subject' => ['nullable', 'string', 'max:255'],
            'body_html' => ['nullable', 'string', 'max:500000'],
            'body_text' => ['nullable', 'string', 'max:200000'],
            'in_reply_to' => ['nullable', 'string', 'max:255'],
            'references' => ['nullable', 'string', 'max:1000'],
            'draft_uid' => ['nullable', 'integer', 'min:1'],
            'attachments' => ['nullable', 'array', 'max:5'],
            'attachments.*' => ['file', 'max:10240'],
        ]);

        $toEmails = $this->parseAndValidateEmails($validated['to'], 'to');
        $ccEmails = $this->parseAndValidateEmails($validated['cc'] ?? '', 'cc');
        $bccEmails = $this->parseAndValidateEmails($validated['bcc'] ?? '', 'bcc');

        $subject = trim((string) ($validated['subject'] ?? '')) ?: '(No subject)';
        $bodyHtml = trim((string) ($validated['body_html'] ?? ''));
        $bodyText = trim((string) ($validated['body_text'] ?? ''));

        if ($bodyHtml === '' && $bodyText === '') {
            throw ValidationException::withMessages([
                'body_html' => ['Please write a message body before sending.'],
            ]);
        }

        if ($bodyText === '' && $bodyHtml !== '') {
            $bodyText = trim(html_entity_decode(strip_tags(str_replace(['<br>', '<br/>', '<br />', '</p>', '</div>'], "\n", $bodyHtml)), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        }
        if ($bodyHtml === '' && $bodyText !== '') {
            $bodyHtml = nl2br(e($bodyText));
        }

        $fromAddress = (string) config('superadmin_mail.from.address', config('superadmin_mail.username'));
        $fromName = (string) config('superadmin_mail.from.name', config('app.name', 'PAAMCOS'));

        $attachmentFiles = [];
        foreach ($request->file('attachments', []) as $file) {
            $attachmentFiles[] = [
                'path' => $file->getRealPath(),
                'name' => $file->getClientOriginalName(),
                'mime' => $file->getMimeType() ?: 'application/octet-stream',
            ];
        }

        $mailable = new SuperAdminComposeMail(
            fromAddress: $fromAddress,
            fromName: $fromName,
            subjectText: $subject,
            bodyHtml: $bodyHtml,
            bodyText: $bodyText,
            inReplyTo: $validated['in_reply_to'] ?? null,
            referencesHeader: $validated['references'] ?? null,
            attachmentFiles: $attachmentFiles,
        );

        $sentMessage = null;

        try {
            $pendingMail = Mail::mailer('superadmin')->to($toEmails);
            if (! empty($ccEmails)) {
                $pendingMail->cc($ccEmails);
            }
            if (! empty($bccEmails)) {
                $pendingMail->bcc($bccEmails);
            }
            $sentMessage = $pendingMail->send($mailable);
        } catch (Throwable $e) {
            Log::error('Super Admin Mail SMTP send failed', [
                'error' => $e->getMessage(),
                'to' => $toEmails,
            ]);

            if ($request->expectsJson()) {
                return response()->json([
                    'success' => false,
                    'error' => 'Failed to send email: '.$e->getMessage(),
                ], 422);
            }

            return back()->withErrors(['mail' => 'Failed to send email: '.$e->getMessage()])->withInput();
        }

        // Append sent message into IMAP Sent folder and remove draft if sent from Drafts.
        if ($this->imap->isConfigured()) {
            try {
                $rawMime = $sentMessage !== null
                    ? $sentMessage->getSymfonySentMessage()->getOriginalMessage()->toString()
                    : $mailable->toRawMime($toEmails, $ccEmails, $bccEmails);

                $this->imap->appendMessage('sent', $rawMime, ['\\Seen']);
                if (! empty($validated['draft_uid'])) {
                    $this->imap->deleteMessagesPermanently('drafts', [(int) $validated['draft_uid']]);
                }
            } catch (Throwable $e) {
                Log::warning('Super Admin Mail sent successfully but IMAP Sent append failed', [
                    'error' => $e->getMessage(),
                ]);
            }
        }

        AuditLog::record(
            event: 'superadmin_mail_sent',
            description: "Super Admin sent email '{$subject}' to ".implode(', ', $toEmails),
            auditable: Auth::user(),
            user: Auth::user(),
            newValues: [
                'from' => $fromAddress,
                'to' => $toEmails,
                'cc' => $ccEmails,
                'subject' => $subject,
            ]
        );

        if ($request->expectsJson()) {
            return response()->json([
                'success' => true,
                'message' => 'Email sent successfully to '.implode(', ', $toEmails).'.',
            ]);
        }

        return redirect()
            ->route('superadmin.mail.index', ['folder' => 'inbox'])
            ->with('success', 'Email sent successfully.');
    }

    public function saveDraft(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'to' => ['nullable', 'string', 'max:2000'],
            'cc' => ['nullable', 'string', 'max:2000'],
            'bcc' => ['nullable', 'string', 'max:2000'],
            'subject' => ['nullable', 'string', 'max:255'],
            'body_html' => ['nullable', 'string', 'max:500000'],
            'body_text' => ['nullable', 'string', 'max:200000'],
            'draft_uid' => ['nullable', 'integer', 'min:1'],
        ]);

        $fromAddress = (string) config('superadmin_mail.from.address', config('superadmin_mail.username'));
        $fromName = (string) config('superadmin_mail.from.name', config('app.name', 'PAAMCOS'));

        $email = (new Email)
            ->from(new Address($fromAddress, $fromName))
            ->subject(trim((string) ($validated['subject'] ?? '')) ?: '(No subject)');

        $toEmails = $this->extractValidEmailsOnly((string) ($validated['to'] ?? ''));
        $ccEmails = $this->extractValidEmailsOnly((string) ($validated['cc'] ?? ''));
        $bccEmails = $this->extractValidEmailsOnly((string) ($validated['bcc'] ?? ''));

        if (! empty($toEmails)) {
            $email->to(...$toEmails);
        }
        if (! empty($ccEmails)) {
            $email->cc(...$ccEmails);
        }
        if (! empty($bccEmails)) {
            $email->bcc(...$bccEmails);
        }

        $bodyHtml = (string) ($validated['body_html'] ?? '');
        $bodyText = (string) ($validated['body_text'] ?? '');
        if ($bodyHtml !== '') {
            $email->html($bodyHtml);
        }
        if ($bodyText !== '') {
            $email->text($bodyText);
        } elseif ($bodyHtml === '') {
            $email->text('');
        }

        try {
            if (! empty($validated['draft_uid'])) {
                $this->imap->deleteMessagesPermanently('drafts', [(int) $validated['draft_uid']]);
            }
            $this->imap->appendMessage('drafts', $email->toString(), ['\\Draft', '\\Seen']);
            $counts = $this->imap->getFolderCounts();

            return response()->json([
                'success' => true,
                'message' => 'Draft saved.',
                'folders' => $counts['folders'],
            ]);
        } catch (Throwable $e) {
            return response()->json([
                'success' => false,
                'error' => 'Failed to save draft: '.$e->getMessage(),
            ], 422);
        }
    }

    public function toggleStar(Request $request, string $folder, int $uid): JsonResponse
    {
        $folder = $this->normalizeFolder($folder);
        $starred = $request->boolean('starred');

        try {
            $this->imap->setFlag($folder, [$uid], '\\Flagged', $starred);
            $counts = $this->imap->getFolderCounts();

            return response()->json([
                'success' => true,
                'starred' => $starred,
                'folders' => $counts['folders'],
            ]);
        } catch (Throwable $e) {
            return response()->json([
                'success' => false,
                'error' => $e->getMessage(),
            ], 422);
        }
    }

    public function bulkAction(Request $request): JsonResponse|RedirectResponse
    {
        $validated = $request->validate([
            'folder' => ['required', 'string'],
            'action' => [
                'required',
                'string',
                Rule::in([
                    'mark_read',
                    'mark_unread',
                    'star',
                    'unstar',
                    'archive',
                    'spam',
                    'trash',
                    'restore',
                    'delete_forever',
                ]),
            ],
            'uids' => ['required', 'array', 'min:1'],
            'uids.*' => ['integer', 'min:1'],
        ]);

        $folder = $this->normalizeFolder($validated['folder']);
        $uids = array_map('intval', $validated['uids']);
        $action = $validated['action'];

        try {
            match ($action) {
                'mark_read' => $this->imap->setFlag($folder, $uids, '\\Seen', true),
                'mark_unread' => $this->imap->setFlag($folder, $uids, '\\Seen', false),
                'star' => $this->imap->setFlag($folder, $uids, '\\Flagged', true),
                'unstar' => $this->imap->setFlag($folder, $uids, '\\Flagged', false),
                'archive' => $this->imap->moveMessages($folder, $uids, 'archive'),
                'spam' => $this->imap->moveMessages($folder, $uids, 'spam'),
                'trash' => $this->imap->moveMessages($folder, $uids, 'trash'),
                'restore' => $this->imap->moveMessages($folder, $uids, 'inbox'),
                'delete_forever' => $this->imap->deleteMessagesPermanently($folder, $uids),
            };

            $counts = $this->imap->getFolderCounts();
            Cache::put('superadmin_mail.inbox_unread_count', $counts['folders']['inbox']['unseen'] ?? 0, now()->addMinutes(15));

            if ($request->expectsJson()) {
                return response()->json([
                    'success' => true,
                    'folders' => $counts['folders'],
                    'quota' => $counts['quota'],
                ]);
            }

            return redirect()
                ->route('superadmin.mail.index', ['folder' => $folder])
                ->with('success', 'Mailbox updated successfully.');
        } catch (Throwable $e) {
            if ($request->expectsJson()) {
                return response()->json([
                    'success' => false,
                    'error' => $e->getMessage(),
                ], 422);
            }

            return back()->withErrors(['mail' => $e->getMessage()]);
        }
    }

    public function contacts(Request $request): JsonResponse
    {
        $query = trim((string) $request->input('q', ''));
        if (mb_strlen($query) < 1) {
            return response()->json(['contacts' => []]);
        }

        $users = User::query()
            ->whereNotNull('email')
            ->where('email', '!=', '')
            ->where(function ($q) use ($query): void {
                $q->where('name', 'like', "%{$query}%")
                    ->orWhere('email', 'like', "%{$query}%");
            })
            ->limit(10)
            ->get(['name', 'email'])
            ->map(fn (User $u): array => [
                'name' => $u->name,
                'email' => $u->email,
                'label' => 'User',
            ]);

        $agents = Agent::query()
            ->whereNotNull('email')
            ->where('email', '!=', '')
            ->where(function ($q) use ($query): void {
                $q->where('name', 'like', "%{$query}%")
                    ->orWhere('email', 'like', "%{$query}%")
                    ->orWhere('member_code', 'like', "%{$query}%");
            })
            ->limit(10)
            ->get(['name', 'email', 'member_code'])
            ->map(fn (Agent $a): array => [
                'name' => $a->name,
                'email' => $a->email,
                'label' => $a->member_code ?: 'Agent',
            ]);

        $merged = $users->concat($agents)
            ->unique(fn (array $item): string => strtolower($item['email']))
            ->take(12)
            ->values();

        return response()->json(['contacts' => $merged]);
    }

    protected function normalizeFolder(string $folder): string
    {
        $clean = strtolower(trim($folder));

        return array_key_exists($clean, ImapClientService::FOLDER_LABELS) ? $clean : 'inbox';
    }

    /**
     * @return array<string, array{key: string, label: string, mailbox: string, messages: int, unseen: int}>
     */
    protected function emptyFolderCounts(): array
    {
        $folders = [];
        foreach (ImapClientService::FOLDER_LABELS as $key => $label) {
            $folders[$key] = [
                'key' => $key,
                'label' => $label,
                'mailbox' => $this->imap->resolveMailbox($key),
                'messages' => 0,
                'unseen' => 0,
            ];
        }

        return $folders;
    }

    /**
     * Parse comma/semicolon-separated email addresses and throw validation error on invalid address.
     *
     * @return list<string>
     */
    protected function parseAndValidateEmails(string $raw, string $field): array
    {
        $trimmed = trim($raw);
        if ($trimmed === '') {
            return [];
        }

        $parts = preg_split('/[,;]+/', $trimmed) ?: [];
        $valid = [];

        foreach ($parts as $part) {
            $candidate = trim($part);
            if ($candidate === '') {
                continue;
            }
            if (preg_match('/<([^<>]+)>/', $candidate, $m)) {
                $candidate = trim($m[1]);
            }
            if (! filter_var($candidate, FILTER_VALIDATE_EMAIL)) {
                throw ValidationException::withMessages([
                    $field => ["Invalid email address: {$candidate}"],
                ]);
            }
            $valid[] = $candidate;
        }

        if ($field === 'to' && empty($valid)) {
            throw ValidationException::withMessages([
                'to' => ['Please enter at least one valid recipient email address.'],
            ]);
        }

        return array_values(array_unique($valid));
    }

    /**
     * @return list<string>
     */
    protected function extractValidEmailsOnly(string $raw): array
    {
        $parts = preg_split('/[,;]+/', trim($raw)) ?: [];
        $valid = [];
        foreach ($parts as $part) {
            $candidate = trim($part);
            if (preg_match('/<([^<>]+)>/', $candidate, $m)) {
                $candidate = trim($m[1]);
            }
            if ($candidate !== '' && filter_var($candidate, FILTER_VALIDATE_EMAIL)) {
                $valid[] = $candidate;
            }
        }

        return array_values(array_unique($valid));
    }
}
