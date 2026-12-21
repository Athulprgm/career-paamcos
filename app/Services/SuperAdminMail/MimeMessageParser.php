<?php

namespace App\Services\SuperAdminMail;

use Carbon\Carbon;

class MimeMessageParser
{
    /**
     * Parse raw RFC822 headers block into lowercase-keyed array.
     *
     * @return array<string, string>
     */
    public function parseHeaders(string $rawHeaders): array
    {
        $normalized = str_replace(["\r\n", "\r"], "\n", $rawHeaders);
        // Unfold continuation lines per RFC 5322.
        $unfolded = preg_replace("/\n[ \t]+/", ' ', $normalized) ?? $normalized;
        $lines = explode("\n", $unfolded);

        $headers = [];
        foreach ($lines as $line) {
            $colonPos = strpos($line, ':');
            if ($colonPos === false) {
                continue;
            }

            $name = strtolower(trim(substr($line, 0, $colonPos)));
            $value = trim(substr($line, $colonPos + 1));

            if ($name === '') {
                continue;
            }

            if (isset($headers[$name])) {
                $headers[$name] .= ', '.$value;
            } else {
                $headers[$name] = $value;
            }
        }

        return $headers;
    }

    /**
     * Decode RFC 2047 MIME-encoded header values cleanly to UTF-8.
     */
    public function decodeHeader(?string $value): string
    {
        if ($value === null || trim($value) === '') {
            return '';
        }

        // Collapse whitespace between adjacent RFC 2047 encoded words.
        $collapsed = preg_replace('/(\?=)\s+(=\?)/', '$1$2', $value) ?? $value;

        if (function_exists('iconv_mime_decode')) {
            $decoded = @iconv_mime_decode($collapsed, ICONV_MIME_DECODE_CONTINUE_ON_ERROR, 'UTF-8');
            if ($decoded !== false) {
                return trim($decoded);
            }
        }

        if (function_exists('mb_decode_mimeheader')) {
            return trim((string) @mb_decode_mimeheader($collapsed));
        }

        return trim($value);
    }

    /**
     * Parse an address header into a list of structured contacts.
     *
     * @return list<array{name: string, email: string, display: string}>
     */
    public function parseAddressList(?string $header): array
    {
        $decoded = $this->decodeHeader($header);
        if ($decoded === '') {
            return [];
        }

        $parts = $this->splitAddresses($decoded);
        $addresses = [];

        foreach ($parts as $part) {
            $part = trim($part);
            if ($part === '') {
                continue;
            }

            if (preg_match('/^(.*)<([^<>@\s]+@[^<>@\s]+)>$/', $part, $matches)) {
                $name = trim($matches[1], " \t\n\r\0\x0B\"'");
                $email = trim($matches[2]);
            } elseif (preg_match('/[A-Z0-9._%+\-]+@[A-Z0-9.\-]+\.[A-Z]{2,}/i', $part, $matches)) {
                $email = trim($matches[0]);
                $name = trim(str_replace($email, '', $part), " \t\n\r\0\x0B\"'<>");
            } else {
                $name = $part;
                $email = $part;
            }

            $display = $name !== '' && strcasecmp($name, $email) !== 0
                ? "{$name} <{$email}>"
                : $email;

            $addresses[] = [
                'name' => $name !== '' ? $name : $email,
                'email' => $email,
                'display' => $display,
            ];
        }

        return $addresses;
    }

    /**
     * Parse a full RFC822 message into metadata, sanitized HTML, plain text, and attachments.
     *
     * @return array{
     *   headers: array<string, string>,
     *   raw_headers: string,
     *   subject: string,
     *   from: array{name: string, email: string, display: string},
     *   to: list<array{name: string, email: string, display: string}>,
     *   cc: list<array{name: string, email: string, display: string}>,
     *   reply_to: list<array{name: string, email: string, display: string}>,
     *   date_iso: ?string,
     *   date_human: string,
     *   message_id: string,
     *   in_reply_to: string,
     *   references: string,
     *   html: string,
     *   text: string,
     *   snippet: string,
     *   attachments: list<array{index: int, filename: string, mime_type: string, size: int, size_human: string, disposition: string, content_id: ?string, content: string}>
     * }
     */
    public function parseFullMessage(string $rawMessage, bool $includeAttachmentContent = false): array
    {
        [$rawHeaders, $rawBody] = $this->splitHeaderAndBody($rawMessage);
        $headers = $this->parseHeaders($rawHeaders);

        $state = [
            'html_parts' => [],
            'text_parts' => [],
            'inline_cid' => [],
            'attachments' => [],
        ];

        $this->walkMimePart($rawHeaders, $rawBody, $state, $includeAttachmentContent);

        $html = implode("\n<hr style=\"border:none;border-top:1px solid #e2e8f0;margin:16px 0;\">\n", $state['html_parts']);
        $text = implode("\n\n", $state['text_parts']);

        if ($html !== '' && ! empty($state['inline_cid'])) {
            foreach ($state['inline_cid'] as $cid => $dataUri) {
                $html = str_ireplace('cid:'.$cid, $dataUri, $html);
            }
        }

        $sanitizedHtml = $html !== '' ? $this->sanitizeHtml($html) : '';
        $plainForSnippet = $text !== '' ? $text : strip_tags($sanitizedHtml);
        $snippet = $this->makeSnippet($plainForSnippet);

        $fromList = $this->parseAddressList($headers['from'] ?? '');
        $from = $fromList[0] ?? ['name' => 'Unknown Sender', 'email' => '', 'display' => 'Unknown Sender'];

        $dateInfo = $this->parseDate($headers['date'] ?? null);
        $subject = $this->decodeHeader($headers['subject'] ?? '(No subject)');
        if ($subject === '') {
            $subject = '(No subject)';
        }

        return [
            'headers' => $headers,
            'raw_headers' => trim($rawHeaders),
            'subject' => $subject,
            'from' => $from,
            'to' => $this->parseAddressList($headers['to'] ?? ''),
            'cc' => $this->parseAddressList($headers['cc'] ?? ''),
            'reply_to' => $this->parseAddressList($headers['reply-to'] ?? ''),
            'date_iso' => $dateInfo['iso'],
            'date_human' => $dateInfo['human'],
            'message_id' => trim((string) ($headers['message-id'] ?? '')),
            'in_reply_to' => trim((string) ($headers['in-reply-to'] ?? '')),
            'references' => trim((string) ($headers['references'] ?? '')),
            'html' => $sanitizedHtml,
            'text' => trim($text),
            'snippet' => $snippet,
            'attachments' => $state['attachments'],
        ];
    }

    /**
     * Parse Date header safely into ISO and human strings.
     *
     * @return array{iso: ?string, human: string, short: string, timestamp: int}
     */
    public function parseDate(?string $rawDate): array
    {
        if ($rawDate === null || trim($rawDate) === '') {
            return ['iso' => null, 'human' => 'Unknown date', 'short' => '', 'timestamp' => 0];
        }

        $clean = preg_replace('/\s*\([^)]*\)\s*$/', '', trim($rawDate)) ?? trim($rawDate);

        try {
            $tz = (string) config('app.timezone', 'Asia/Kolkata');
            $dt = Carbon::parse($clean)->setTimezone($tz);
            $now = Carbon::now($tz);

            if ($dt->isSameDay($now)) {
                $short = $dt->format('g:i A');
            } elseif ($dt->year === $now->year) {
                $short = $dt->format('M j');
            } else {
                $short = $dt->format('d/m/y');
            }

            return [
                'iso' => $dt->toIso8601String(),
                'human' => $dt->format('D, M j, Y \a\t g:i A'),
                'short' => $short,
                'timestamp' => $dt->getTimestamp(),
            ];
        } catch (\Throwable) {
            return [
                'iso' => null,
                'human' => $rawDate,
                'short' => substr($rawDate, 0, 12),
                'timestamp' => 0,
            ];
        }
    }

    public function formatBytes(int $bytes): string
    {
        if ($bytes < 1024) {
            return $bytes.' B';
        }
        if ($bytes < 1048576) {
            return round($bytes / 1024, 1).' KB';
        }

        return round($bytes / 1048576, 2).' MB';
    }

    public function makeSnippet(string $text, int $limit = 135): string
    {
        $clean = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $clean = preg_replace('/\s+/u', ' ', trim($clean)) ?? '';

        if (mb_strlen($clean) <= $limit) {
            return $clean;
        }

        return rtrim(mb_substr($clean, 0, $limit - 1)).'…';
    }

    /**
     * Sanitize email HTML for safe sandboxed iframe rendering.
     */
    public function sanitizeHtml(string $html): string
    {
        $clean = preg_replace('#<(script|iframe|object|embed|applet|meta|base|link|form)\b[^>]*>.*?</\1>#is', '', $html) ?? $html;
        $clean = preg_replace('#<(script|iframe|object|embed|applet|meta|base|link)\b[^>]*/?>#is', '', $clean) ?? $clean;
        $clean = preg_replace('/\s+on[a-z]+\s*=\s*(?:"[^"]*"|\'[^\']*\'|[^\s>]+)/i', '', $clean) ?? $clean;
        $clean = preg_replace('/(href|src)\s*=\s*(["\'])\s*javascript:[^"\']*\2/i', '$1=$2#$2', $clean) ?? $clean;

        return trim($clean);
    }

    /**
     * Recursively traverse MIME parts and collect HTML, plain text, inline CIDs, and attachments.
     *
     * @param  array{html_parts: list<string>, text_parts: list<string>, inline_cid: array<string, string>, attachments: list<array<string, mixed>>}  $state
     */
    protected function walkMimePart(string $rawHeaders, string $rawBody, array &$state, bool $includeAttachmentContent): void
    {
        $headers = $this->parseHeaders($rawHeaders);
        $contentTypeRaw = $headers['content-type'] ?? 'text/plain; charset=utf-8';
        [$mimeType, $ctParams] = $this->parseParameterizedHeader($contentTypeRaw);
        $mimeType = strtolower($mimeType);

        if (str_starts_with($mimeType, 'multipart/') && ! empty($ctParams['boundary'])) {
            $parts = $this->splitMultipartBody($rawBody, $ctParams['boundary']);
            foreach ($parts as $partRaw) {
                [$partHeaders, $partBody] = $this->splitHeaderAndBody($partRaw);
                $this->walkMimePart($partHeaders, $partBody, $state, $includeAttachmentContent);
            }

            return;
        }

        if ($mimeType === 'message/rfc822') {
            [$nestedHeaders, $nestedBody] = $this->splitHeaderAndBody($rawBody);
            $this->walkMimePart($nestedHeaders, $nestedBody, $state, $includeAttachmentContent);

            return;
        }

        $encoding = strtolower(trim($headers['content-transfer-encoding'] ?? '7bit'));
        $decodedBody = $this->decodeTransferEncoding($rawBody, $encoding);

        $dispositionRaw = $headers['content-disposition'] ?? '';
        [$disposition, $dispParams] = $this->parseParameterizedHeader($dispositionRaw);
        $disposition = strtolower($disposition);

        $contentId = isset($headers['content-id'])
            ? trim($headers['content-id'], " \t\n\r\0\x0B<>")
            : null;

        $filename = $dispParams['filename'] ?? $ctParams['name'] ?? null;
        if ($filename !== null) {
            $filename = $this->decodeHeader($filename);
        }

        $isAttachment = $disposition === 'attachment'
            || ($filename !== null && $filename !== '' && ! in_array($mimeType, ['text/plain', 'text/html'], true));

        if ($contentId !== null && $contentId !== '' && str_starts_with($mimeType, 'image/')) {
            $state['inline_cid'][$contentId] = 'data:'.$mimeType.';base64,'.base64_encode($decodedBody);
            if ($disposition === 'inline' || ! $isAttachment) {
                return;
            }
        }

        if ($isAttachment || (! in_array($mimeType, ['text/plain', 'text/html', 'message/delivery-status', 'text/rfc822-headers'], true) && ! str_starts_with($mimeType, 'text/'))) {
            $resolvedFilename = ($filename !== null && $filename !== '')
                ? $filename
                : 'attachment-'.(count($state['attachments']) + 1).'.bin';

            $size = strlen($decodedBody);
            $state['attachments'][] = [
                'index' => count($state['attachments']),
                'filename' => $resolvedFilename,
                'mime_type' => $mimeType !== '' ? $mimeType : 'application/octet-stream',
                'size' => $size,
                'size_human' => $this->formatBytes($size),
                'disposition' => $disposition !== '' ? $disposition : 'attachment',
                'content_id' => $contentId,
                'content' => $includeAttachmentContent ? $decodedBody : '',
            ];

            return;
        }

        $charset = $ctParams['charset'] ?? 'utf-8';
        $utf8Body = $this->convertToUtf8($decodedBody, $charset);

        if ($mimeType === 'text/html') {
            $state['html_parts'][] = $utf8Body;
        } elseif ($mimeType === 'text/plain' || $mimeType === 'message/delivery-status' || $mimeType === 'text/rfc822-headers' || str_starts_with($mimeType, 'text/')) {
            $state['text_parts'][] = $utf8Body;
        }
    }

    /**
     * @return array{0: string, 1: string}
     */
    protected function splitHeaderAndBody(string $raw): array
    {
        $pos = strpos($raw, "\r\n\r\n");
        if ($pos !== false) {
            return [substr($raw, 0, $pos), substr($raw, $pos + 4)];
        }

        $posLf = strpos($raw, "\n\n");
        if ($posLf !== false) {
            return [substr($raw, 0, $posLf), substr($raw, $posLf + 2)];
        }

        return [$raw, ''];
    }

    /**
     * @return list<string>
     */
    protected function splitMultipartBody(string $body, string $boundary): array
    {
        $delimiter = '--'.$boundary;
        $chunks = explode($delimiter, $body);
        $parts = [];

        foreach ($chunks as $index => $chunk) {
            if ($index === 0) {
                continue;
            }
            if (str_starts_with(ltrim($chunk), '--')) {
                break;
            }
            $trimmed = ltrim($chunk, "\r\n");
            $trimmed = rtrim($trimmed, "\r\n");
            if ($trimmed !== '') {
                $parts[] = $trimmed;
            }
        }

        return $parts;
    }

    /**
     * @return array{0: string, 1: array<string, string>}
     */
    protected function parseParameterizedHeader(string $header): array
    {
        $segments = $this->splitSemicolonParams($header);
        $main = trim((string) array_shift($segments));
        $params = [];

        foreach ($segments as $segment) {
            $eqPos = strpos($segment, '=');
            if ($eqPos === false) {
                continue;
            }
            $key = strtolower(trim(substr($segment, 0, $eqPos)));
            $val = trim(substr($segment, $eqPos + 1));
            $val = trim($val, "\"' \t\r\n");
            if ($key !== '') {
                $params[$key] = $val;
            }
        }

        return [$main, $params];
    }

    /**
     * @return list<string>
     */
    protected function splitSemicolonParams(string $input): array
    {
        $result = [];
        $current = '';
        $inQuotes = false;
        $len = strlen($input);

        for ($i = 0; $i < $len; $i++) {
            $ch = $input[$i];
            if ($ch === '"' && ($i === 0 || $input[$i - 1] !== '\\')) {
                $inQuotes = ! $inQuotes;
            }
            if ($ch === ';' && ! $inQuotes) {
                $result[] = $current;
                $current = '';

                continue;
            }
            $current .= $ch;
        }

        if ($current !== '') {
            $result[] = $current;
        }

        return $result;
    }

    /**
     * @return list<string>
     */
    protected function splitAddresses(string $input): array
    {
        $result = [];
        $current = '';
        $inQuotes = false;
        $angleDepth = 0;
        $len = strlen($input);

        for ($i = 0; $i < $len; $i++) {
            $ch = $input[$i];
            if ($ch === '"' && ($i === 0 || $input[$i - 1] !== '\\')) {
                $inQuotes = ! $inQuotes;
            } elseif (! $inQuotes && $ch === '<') {
                $angleDepth++;
            } elseif (! $inQuotes && $ch === '>' && $angleDepth > 0) {
                $angleDepth--;
            }

            if ($ch === ',' && ! $inQuotes && $angleDepth === 0) {
                $result[] = $current;
                $current = '';

                continue;
            }
            $current .= $ch;
        }

        if ($current !== '') {
            $result[] = $current;
        }

        return $result;
    }

    protected function decodeTransferEncoding(string $body, string $encoding): string
    {
        return match ($encoding) {
            'base64' => base64_decode(preg_replace('/\s+/', '', $body) ?? $body, true) ?: '',
            'quoted-printable' => quoted_printable_decode($body),
            default => $body,
        };
    }

    protected function convertToUtf8(string $content, string $charset): string
    {
        $cleanCharset = strtoupper(trim($charset, "\"' "));
        if ($cleanCharset === '' || $cleanCharset === 'UTF-8' || $cleanCharset === 'UTF8' || $cleanCharset === 'US-ASCII' || $cleanCharset === 'ASCII') {
            return mb_check_encoding($content, 'UTF-8')
                ? $content
                : (string) mb_convert_encoding($content, 'UTF-8', 'ISO-8859-1');
        }

        if (function_exists('iconv')) {
            $converted = @iconv($cleanCharset, 'UTF-8//IGNORE', $content);
            if ($converted !== false) {
                return $converted;
            }
        }

        return (string) @mb_convert_encoding($content, 'UTF-8', $cleanCharset);
    }
}
