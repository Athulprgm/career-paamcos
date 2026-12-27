<?php

namespace App\Services\SuperAdminMail;

use Illuminate\Support\Facades\Cache;
use RuntimeException;

class ImapClientService
{
    public const FOLDER_LABELS = [
        'inbox' => 'Inbox',
        'starred' => 'Starred',
        'sent' => 'Sent',
        'drafts' => 'Drafts',
        'archive' => 'Archive',
        'spam' => 'Spam',
        'trash' => 'Trash',
    ];

    /** @var resource|null */
    protected $stream = null;

    protected int $tagCounter = 0;

    protected ?string $selectedMailbox = null;

    public function __construct(
        protected MimeMessageParser $parser
    ) {}

    public function __destruct()
    {
        $this->disconnect();
    }

    public function isConfigured(): bool
    {
        return trim((string) config('superadmin_mail.username')) !== ''
            && trim((string) config('superadmin_mail.password')) !== ''
            && trim((string) config('superadmin_mail.imap.host')) !== '';
    }

    /**
     * Resolve logical folder key to IMAP mailbox name.
     */
    public function resolveMailbox(string $folderKey): string
    {
        $folders = config('superadmin_mail.folders', []);
        $key = strtolower(trim($folderKey));

        return (string) ($folders[$key] ?? $folders['inbox'] ?? 'INBOX');
    }

    /**
     * Fetch folder summary counts (total & unseen) and Starred count in INBOX.
     *
     * @return array{
     *   folders: array<string, array{key: string, label: string, mailbox: string, messages: int, unseen: int}>,
     *   quota: ?array{used_kb: int, limit_kb: int, percent: float}
     * }
     */
    public function getFolderCounts(): array
    {
        $this->ensureConnected();

        $foldersConfig = config('superadmin_mail.folders', []);
        $folders = [];

        foreach (self::FOLDER_LABELS as $key => $label) {
            if ($key === 'starred') {
                $inboxName = (string) ($foldersConfig['inbox'] ?? 'INBOX');
                $starredUids = $this->searchUids($inboxName, 'FLAGGED');
                $folders[$key] = [
                    'key' => $key,
                    'label' => $label,
                    'mailbox' => $inboxName,
                    'messages' => count($starredUids),
                    'unseen' => 0,
                ];

                continue;
            }

            $mailbox = (string) ($foldersConfig[$key] ?? 'INBOX');
            $status = $this->mailboxStatus($mailbox);
            $folders[$key] = [
                'key' => $key,
                'label' => $label,
                'mailbox' => $mailbox,
                'messages' => $status['messages'],
                'unseen' => $status['unseen'],
            ];
        }

        if (isset($folders['inbox'])) {
            Cache::put('superadmin_mail.inbox_unread_count', $folders['inbox']['unseen'], now()->addMinutes(15));
        }

        return [
            'folders' => $folders,
            'quota' => $this->fetchQuota(),
        ];
    }

    /**
     * List paginated messages for a folder with optional search and filter.
     *
     * @return array{
     *   folder: string,
     *   mailbox: string,
     *   total: int,
     *   page: int,
     *   per_page: int,
     *   last_page: int,
     *   messages: list<array<string, mixed>>
     * }
     */
    public function listMessages(
        string $folderKey = 'inbox',
        int $page = 1,
        ?int $perPage = null,
        string $search = '',
        string $filter = 'all'
    ): array {
        $this->ensureConnected();

        $perPage = max(5, min(100, $perPage ?? (int) config('superadmin_mail.per_page', 25)));
        $page = max(1, $page);
        $mailbox = $this->resolveMailbox($folderKey);

        $criteriaParts = [];
        if ($folderKey === 'starred' || $filter === 'starred') {
            $criteriaParts[] = 'FLAGGED';
        }
        if ($filter === 'unread') {
            $criteriaParts[] = 'UNSEEN';
        }

        $cleanSearch = trim($search);
        if ($cleanSearch !== '') {
            $escaped = $this->quoteImapString($cleanSearch);
            $criteriaParts[] = "OR OR FROM {$escaped} SUBJECT {$escaped} TEXT {$escaped}";
        }

        $criteria = ! empty($criteriaParts) ? implode(' ', $criteriaParts) : 'ALL';
        $uids = $this->searchUids($mailbox, $criteria);
        rsort($uids, SORT_NUMERIC);

        $total = count($uids);
        $lastPage = max(1, (int) ceil($total / $perPage));
        $page = min($page, $lastPage);
        $offset = ($page - 1) * $perPage;
        $pageUids = array_slice($uids, $offset, $perPage);

        $messages = ! empty($pageUids)
            ? $this->fetchSummaries($mailbox, $pageUids)
            : [];

        // Preserve descending UID order matching $pageUids.
        $byUid = [];
        foreach ($messages as $item) {
            $byUid[$item['uid']] = $item;
        }
        $ordered = [];
        foreach ($pageUids as $uid) {
            if (isset($byUid[$uid])) {
                $ordered[] = $byUid[$uid];
            }
        }

        return [
            'folder' => $folderKey,
            'mailbox' => $mailbox,
            'total' => $total,
            'page' => $page,
            'per_page' => $perPage,
            'last_page' => $lastPage,
            'messages' => $ordered,
        ];
    }

    /**
     * Fetch a single full message by UID.
     *
     * @return array<string, mixed>
     */
    public function getMessage(string $folderKey, int $uid, bool $markSeen = true): array
    {
        $this->ensureConnected();
        $mailbox = $this->resolveMailbox($folderKey);
        $this->selectMailbox($mailbox, ! $markSeen);

        $responses = $this->sendCommand("UID FETCH {$uid} (UID FLAGS RFC822.SIZE INTERNALDATE BODY.PEEK[])");

        $fetched = null;
        foreach ($responses as $resp) {
            if (str_contains($resp['line'], ' FETCH ')) {
                $fetched = $resp;
                break;
            }
        }

        if ($fetched === null) {
            throw new RuntimeException("Message UID {$uid} was not found in {$mailbox}.");
        }

        $flags = $this->extractFlags($fetched['line']);
        $rawBody = $fetched['literals'][0] ?? '';
        $parsed = $this->parser->parseFullMessage($rawBody, false);

        if ($markSeen && ! in_array('\\Seen', $flags, true)) {
            $this->sendCommand("UID STORE {$uid} +FLAGS.SILENT (\\Seen)");
            $flags[] = '\\Seen';
        }

        return array_merge($parsed, [
            'uid' => $uid,
            'folder' => $folderKey,
            'mailbox' => $mailbox,
            'flags' => array_values(array_unique($flags)),
            'is_seen' => in_array('\\Seen', $flags, true),
            'is_starred' => in_array('\\Flagged', $flags, true),
            'is_draft' => in_array('\\Draft', $flags, true),
            'size' => $this->extractSize($fetched['line']),
            'size_human' => $this->parser->formatBytes($this->extractSize($fetched['line'])),
        ]);
    }

    /**
     * Fetch raw attachment bytes for download.
     *
     * @return array{filename: string, mime_type: string, size: int, content: string}
     */
    public function getAttachment(string $folderKey, int $uid, int $attachmentIndex): array
    {
        $this->ensureConnected();
        $mailbox = $this->resolveMailbox($folderKey);
        $this->selectMailbox($mailbox, true);

        $responses = $this->sendCommand("UID FETCH {$uid} (UID BODY.PEEK[])");

        $rawBody = '';
        foreach ($responses as $resp) {
            if (str_contains($resp['line'], ' FETCH ')) {
                $rawBody = $resp['literals'][0] ?? '';
                break;
            }
        }

        if ($rawBody === '') {
            throw new RuntimeException("Message UID {$uid} not found.");
        }

        $parsed = $this->parser->parseFullMessage($rawBody, true);
        if (! isset($parsed['attachments'][$attachmentIndex])) {
            throw new RuntimeException('Requested attachment does not exist on this message.');
        }

        $att = $parsed['attachments'][$attachmentIndex];

        return [
            'filename' => (string) $att['filename'],
            'mime_type' => (string) $att['mime_type'],
            'size' => (int) $att['size'],
            'content' => (string) $att['content'],
        ];
    }

    /**
     * Set or clear an IMAP flag (\Seen, \Flagged, \Deleted) for given UIDs.
     *
     * @param  list<int>  $uids
     */
    public function setFlag(string $folderKey, array $uids, string $flag, bool $add = true): void
    {
        $cleanUids = $this->sanitizeUids($uids);
        if (empty($cleanUids)) {
            return;
        }

        $this->ensureConnected();
        $mailbox = $this->resolveMailbox($folderKey);
        $this->selectMailbox($mailbox, false);

        $op = $add ? '+FLAGS.SILENT' : '-FLAGS.SILENT';
        $uidSet = implode(',', $cleanUids);
        $this->sendCommand("UID STORE {$uidSet} {$op} ({$flag})");
    }

    /**
     * Move UIDs from one folder to another using IMAP MOVE (with COPY+EXPUNGE fallback).
     *
     * @param  list<int>  $uids
     */
    public function moveMessages(string $fromFolderKey, array $uids, string $toFolderKey): void
    {
        $cleanUids = $this->sanitizeUids($uids);
        if (empty($cleanUids)) {
            return;
        }

        $this->ensureConnected();
        $sourceMailbox = $this->resolveMailbox($fromFolderKey);
        $targetMailbox = $this->resolveMailbox($toFolderKey);

        if ($sourceMailbox === $targetMailbox) {
            return;
        }

        $this->selectMailbox($sourceMailbox, false);
        $uidSet = implode(',', $cleanUids);
        $quotedTarget = $this->quoteImapString($targetMailbox);

        try {
            $this->sendCommand("UID MOVE {$uidSet} {$quotedTarget}");
        } catch (RuntimeException) {
            $this->sendCommand("UID COPY {$uidSet} {$quotedTarget}");
            $this->sendCommand("UID STORE {$uidSet} +FLAGS.SILENT (\\Deleted)");
            $this->sendCommand('EXPUNGE');
        }
    }

    /**
     * Permanently delete messages by UID in the given folder.
     *
     * @param  list<int>  $uids
     */
    public function deleteMessagesPermanently(string $folderKey, array $uids): void
    {
        $cleanUids = $this->sanitizeUids($uids);
        if (empty($cleanUids)) {
            return;
        }

        $this->ensureConnected();
        $mailbox = $this->resolveMailbox($folderKey);
        $this->selectMailbox($mailbox, false);

        $uidSet = implode(',', $cleanUids);
        $this->sendCommand("UID STORE {$uidSet} +FLAGS.SILENT (\\Deleted)");

        try {
            $this->sendCommand("UID EXPUNGE {$uidSet}");
        } catch (RuntimeException) {
            $this->sendCommand('EXPUNGE');
        }
    }

    /**
     * Append a raw RFC822 message (e.g. Sent or Draft) into the target mailbox.
     *
     * @param  list<string>  $flags
     */
    public function appendMessage(string $folderKey, string $rawMime, array $flags = ['\\Seen']): void
    {
        $this->ensureConnected();
        $mailbox = $this->resolveMailbox($folderKey);
        $quotedMailbox = $this->quoteImapString($mailbox);
        $flagString = implode(' ', $flags);
        $normalizedMime = preg_replace("/(?<!\r)\n/", "\r\n", $rawMime) ?? $rawMime;
        $length = strlen($normalizedMime);

        $tag = $this->nextTag();
        $command = "{$tag} APPEND {$quotedMailbox} ({$flagString}) {{$length}}\r\n";
        $this->writeRaw($command);

        // Wait for continuation "+ Ready for literal data"
        $cont = $this->readLine();
        if (! str_starts_with($cont, '+')) {
            throw new RuntimeException("IMAP APPEND rejected: {$cont}");
        }

        $this->writeRaw($normalizedMime."\r\n");
        $this->readTaggedResponse($tag);
    }

    protected function ensureConnected(): void
    {
        if ($this->stream !== null && ! feof($this->stream)) {
            return;
        }

        if (! $this->isConfigured()) {
            throw new RuntimeException('Super Admin mailbox credentials are not configured in environment.');
        }

        $host = (string) config('superadmin_mail.imap.host');
        $port = (int) config('superadmin_mail.imap.port', 993);
        $encryption = strtolower((string) config('superadmin_mail.imap.encryption', 'ssl'));
        $timeout = (int) config('superadmin_mail.imap.timeout', 15);
        $validateCert = (bool) config('superadmin_mail.imap.validate_cert', true);

        $scheme = $encryption === 'ssl' ? 'ssl://' : 'tcp://';
        $context = stream_context_create([
            'ssl' => [
                'verify_peer' => $validateCert,
                'verify_peer_name' => $validateCert,
                'allow_self_signed' => ! $validateCert,
            ],
        ]);

        $errno = 0;
        $errstr = '';
        $stream = @stream_socket_client(
            "{$scheme}{$host}:{$port}",
            $errno,
            $errstr,
            $timeout,
            STREAM_CLIENT_CONNECT,
            $context
        );

        if (! is_resource($stream)) {
            throw new RuntimeException("Unable to connect to IMAP server {$host}:{$port} ({$errstr} [{$errno}]).");
        }

        stream_set_timeout($stream, $timeout);
        $this->stream = $stream;

        $greeting = $this->readLine();
        if (! str_starts_with($greeting, '* OK')) {
            $this->disconnect();
            throw new RuntimeException("Unexpected IMAP greeting: {$greeting}");
        }

        if ($encryption === 'tls') {
            $this->sendCommand('STARTTLS');
            if (! @stream_socket_enable_crypto($this->stream, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) {
                $this->disconnect();
                throw new RuntimeException('Unable to negotiate TLS with IMAP server.');
            }
        }

        $username = $this->quoteImapString((string) config('superadmin_mail.username'));
        $password = $this->quoteImapString((string) config('superadmin_mail.password'));
        $this->sendCommand("LOGIN {$username} {$password}");
    }

    public function disconnect(): void
    {
        if (is_resource($this->stream)) {
            @fwrite($this->stream, $this->nextTag()." LOGOUT\r\n");
            @fclose($this->stream);
        }
        $this->stream = null;
        $this->selectedMailbox = null;
    }

    /**
     * @return array{messages: int, unseen: int}
     */
    protected function mailboxStatus(string $mailbox): array
    {
        $quoted = $this->quoteImapString($mailbox);

        try {
            $responses = $this->sendCommand("STATUS {$quoted} (MESSAGES UNSEEN)");
        } catch (RuntimeException) {
            return ['messages' => 0, 'unseen' => 0];
        }

        $messages = 0;
        $unseen = 0;

        foreach ($responses as $resp) {
            if (preg_match('/MESSAGES\s+(\d+)/i', $resp['line'], $m)) {
                $messages = (int) $m[1];
            }
            if (preg_match('/UNSEEN\s+(\d+)/i', $resp['line'], $u)) {
                $unseen = (int) $u[1];
            }
        }

        return ['messages' => $messages, 'unseen' => $unseen];
    }

    /**
     * @return ?array{used_kb: int, limit_kb: int, percent: float}
     */
    protected function fetchQuota(): ?array
    {
        try {
            $responses = $this->sendCommand('GETQUOTAROOT INBOX');
        } catch (RuntimeException) {
            return null;
        }

        foreach ($responses as $resp) {
            if (preg_match('/\(\s*STORAGE\s+(\d+)\s+(\d+)\s*\)/i', $resp['line'], $m)) {
                $used = (int) $m[1];
                $limit = max(1, (int) $m[2]);

                return [
                    'used_kb' => $used,
                    'limit_kb' => $limit,
                    'percent' => round(min(100, ($used / $limit) * 100), 1),
                ];
            }
        }

        return null;
    }

    /**
     * @return list<int>
     */
    protected function searchUids(string $mailbox, string $criteria): array
    {
        try {
            $this->selectMailbox($mailbox, true);
            $responses = $this->sendCommand("UID SEARCH {$criteria}");
        } catch (RuntimeException) {
            return [];
        }

        $uids = [];
        foreach ($responses as $resp) {
            if (preg_match('/^\*\s+SEARCH\s+(.+)$/i', trim($resp['line']), $m)) {
                foreach (preg_split('/\s+/', trim($m[1])) ?: [] as $token) {
                    if (ctype_digit($token)) {
                        $uids[] = (int) $token;
                    }
                }
            }
        }

        return $uids;
    }

    /**
     * @param  list<int>  $uids
     * @return list<array<string, mixed>>
     */
    protected function fetchSummaries(string $mailbox, array $uids): array
    {
        $this->selectMailbox($mailbox, true);
        $uidSet = implode(',', $uids);
        $responses = $this->sendCommand(
            "UID FETCH {$uidSet} (UID FLAGS RFC822.SIZE INTERNALDATE BODY.PEEK[HEADER.FIELDS (DATE FROM TO SUBJECT CONTENT-TYPE)] BODYSTRUCTURE)"
        );

        $summaries = [];
        foreach ($responses as $resp) {
            if (! str_contains($resp['line'], ' FETCH ')) {
                continue;
            }

            if (! preg_match('/\bUID\s+(\d+)/i', $resp['line'], $uidMatch)) {
                continue;
            }

            $uid = (int) $uidMatch[1];
            $flags = $this->extractFlags($resp['line']);
            $size = $this->extractSize($resp['line']);
            $rawHeaders = $resp['literals'][0] ?? '';
            $headers = $this->parser->parseHeaders($rawHeaders);

            $fromList = $this->parser->parseAddressList($headers['from'] ?? '');
            $toList = $this->parser->parseAddressList($headers['to'] ?? '');
            $from = $fromList[0] ?? ['name' => 'Unknown', 'email' => '', 'display' => 'Unknown'];

            $subject = $this->parser->decodeHeader($headers['subject'] ?? '(No subject)');
            if ($subject === '') {
                $subject = '(No subject)';
            }

            $dateInfo = $this->parser->parseDate($headers['date'] ?? $this->extractInternalDate($resp['line']));
            $hasAttachments = (bool) preg_match('/"ATTACHMENT"/i', $resp['line']);

            $summaries[] = [
                'uid' => $uid,
                'flags' => $flags,
                'is_seen' => in_array('\\Seen', $flags, true),
                'is_starred' => in_array('\\Flagged', $flags, true),
                'is_draft' => in_array('\\Draft', $flags, true),
                'from' => $from,
                'to' => $toList,
                'subject' => $subject,
                'date_human' => $dateInfo['human'],
                'date_short' => $dateInfo['short'],
                'timestamp' => $dateInfo['timestamp'],
                'size' => $size,
                'size_human' => $this->parser->formatBytes($size),
                'has_attachments' => $hasAttachments,
            ];
        }

        return $summaries;
    }

    protected function selectMailbox(string $mailbox, bool $readOnly): void
    {
        $quoted = $this->quoteImapString($mailbox);
        $cmd = $readOnly ? "EXAMINE {$quoted}" : "SELECT {$quoted}";

        if ($this->selectedMailbox === ($readOnly ? 'RO:' : 'RW:').$mailbox) {
            return;
        }

        $this->sendCommand($cmd);
        $this->selectedMailbox = ($readOnly ? 'RO:' : 'RW:').$mailbox;
    }

    /**
     * @return list<array{line: string, literals: list<string>}>
     */
    protected function sendCommand(string $command): array
    {
        $tag = $this->nextTag();
        $this->writeRaw("{$tag} {$command}\r\n");

        return $this->readTaggedResponse($tag);
    }

    /**
     * Read IMAP untagged responses (including exact-byte literals) until tagged completion line.
     *
     * @return list<array{line: string, literals: list<string>}>
     */
    protected function readTaggedResponse(string $tag): array
    {
        $items = [];

        while (true) {
            $line = $this->readLine();
            $literals = [];

            // Consume any literal blocks belonging to this IMAP response item.
            while (preg_match('/\{(\d+)\}\r?\n$/', $line, $litMatch)) {
                $literalSize = (int) $litMatch[1];
                $literals[] = $this->readExactBytes($literalSize);
                $line .= $this->readLine();
            }

            if (str_starts_with($line, "{$tag} ")) {
                $statusPart = substr($line, strlen($tag) + 1);
                if (! str_starts_with(strtoupper($statusPart), 'OK')) {
                    throw new RuntimeException("IMAP command failed: {$line}");
                }

                return $items;
            }

            $items[] = [
                'line' => rtrim($line, "\r\n"),
                'literals' => $literals,
            ];
        }
    }

    protected function writeRaw(string $data): void
    {
        if (! is_resource($this->stream)) {
            throw new RuntimeException('IMAP socket is not connected.');
        }

        $total = strlen($data);
        $written = 0;

        while ($written < $total) {
            $bytes = @fwrite($this->stream, substr($data, $written));
            if ($bytes === false || $bytes === 0) {
                throw new RuntimeException('Failed writing to IMAP socket.');
            }
            $written += $bytes;
        }
    }

    protected function readLine(): string
    {
        if (! is_resource($this->stream)) {
            throw new RuntimeException('IMAP socket is not connected.');
        }

        $line = @fgets($this->stream, 65536);
        if ($line === false) {
            $meta = stream_get_meta_data($this->stream);
            if (! empty($meta['timed_out'])) {
                throw new RuntimeException('IMAP connection timed out.');
            }

            throw new RuntimeException('Unexpected EOF from IMAP server.');
        }

        return $line;
    }

    protected function readExactBytes(int $length): string
    {
        if ($length <= 0) {
            return '';
        }

        $buffer = '';
        $remaining = $length;

        while ($remaining > 0) {
            $chunk = @fread($this->stream, min(65536, $remaining));
            if ($chunk === false || $chunk === '') {
                throw new RuntimeException('Unexpected EOF while reading IMAP literal.');
            }
            $buffer .= $chunk;
            $remaining -= strlen($chunk);
        }

        return $buffer;
    }

    /**
     * @return list<string>
     */
    protected function extractFlags(string $fetchLine): array
    {
        if (! preg_match('/\bFLAGS\s+\(([^)]*)\)/i', $fetchLine, $m)) {
            return [];
        }

        return array_values(array_filter(preg_split('/\s+/', trim($m[1])) ?: []));
    }

    protected function extractSize(string $fetchLine): int
    {
        if (preg_match('/\bRFC822\.SIZE\s+(\d+)/i', $fetchLine, $m)) {
            return (int) $m[1];
        }

        return 0;
    }

    protected function extractInternalDate(string $fetchLine): ?string
    {
        if (preg_match('/\bINTERNALDATE\s+"([^"]+)"/i', $fetchLine, $m)) {
            return $m[1];
        }

        return null;
    }

    /**
     * @param  list<int>  $uids
     * @return list<int>
     */
    protected function sanitizeUids(array $uids): array
    {
        $clean = [];
        foreach ($uids as $uid) {
            $intUid = (int) $uid;
            if ($intUid > 0) {
                $clean[] = $intUid;
            }
        }

        return array_values(array_unique($clean));
    }

    protected function quoteImapString(string $value): string
    {
        $sanitized = str_replace(["\r", "\n", "\0"], ' ', $value);
        $escaped = str_replace(['\\', '"'], ['\\\\', '\\"'], $sanitized);

        return '"'.$escaped.'"';
    }

    protected function nextTag(): string
    {
        $this->tagCounter++;

        return 'A'.str_pad((string) $this->tagCounter, 4, '0', STR_PAD_LEFT);
    }
}
