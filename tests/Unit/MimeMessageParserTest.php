<?php

namespace Tests\Unit;

use App\Services\SuperAdminMail\MimeMessageParser;
use PHPUnit\Framework\TestCase;

class MimeMessageParserTest extends TestCase
{
    public function test_parses_rfc2047_headers_multipart_html_inline_cid_and_attachments(): void
    {
        $parser = new MimeMessageParser;

        $pngBytes = 'FAKEPNGDATA';
        $attachmentBytes = 'PDF-CONTENT-123';

        $rawMime = implode("\r\n", [
            'Date: Tue, 01 Dec 2026 03:32:38 GMT',
            'From: "cPanel on paamcos.in" <cpanel@paamcos.in>',
            'To: "PAAMCOS" <contact@paamcos.in>',
            'Subject: =?UTF-8?B?W3BhYW1jb3MuaW5dIENsaWVudCBjb25maWd1cmF0aW9uIHNldHRp?= =?UTF-8?B?bmdzIGZvciDigJxjb250YWN0QHBhYW1jb3MuaW7igJ0u?=',
            'Message-ID: <msg-123@paamcos.in>',
            'MIME-Version: 1.0',
            'Content-Type: multipart/mixed; boundary="MIXED123"',
            '',
            '--MIXED123',
            'Content-Type: multipart/alternative; boundary="ALT123"',
            '',
            '--ALT123',
            'Content-Type: text/plain; charset=utf-8',
            'Content-Transfer-Encoding: quoted-printable',
            '',
            'Hello=20World',
            '--ALT123',
            'Content-Type: text/html; charset=utf-8',
            'Content-Transfer-Encoding: 7bit',
            '',
            '<p>Hello <b>World</b></p><img src="cid:logo_cid" onclick="alert(1)"><script>alert(2)</script><a href="javascript:alert(3)">Click</a>',
            '--ALT123--',
            '--MIXED123',
            'Content-Type: image/png; name="logo.png"',
            'Content-Transfer-Encoding: base64',
            'Content-ID: <logo_cid>',
            'Content-Disposition: inline; filename="logo.png"',
            '',
            base64_encode($pngBytes),
            '--MIXED123',
            'Content-Type: application/pdf; name="statement.pdf"',
            'Content-Transfer-Encoding: base64',
            'Content-Disposition: attachment; filename="statement.pdf"',
            '',
            base64_encode($attachmentBytes),
            '--MIXED123--',
            '',
        ]);

        $parsed = $parser->parseFullMessage($rawMime, true);

        $this->assertSame('[paamcos.in] Client configuration settings for “contact@paamcos.in”.', $parsed['subject']);
        $this->assertSame('cPanel on paamcos.in', $parsed['from']['name']);
        $this->assertSame('cpanel@paamcos.in', $parsed['from']['email']);
        $this->assertSame('contact@paamcos.in', $parsed['to'][0]['email']);
        $this->assertSame('Hello World', $parsed['text']);

        // Inline CID replaced & XSS stripped
        $this->assertStringContainsString('data:image/png;base64,'.base64_encode($pngBytes), $parsed['html']);
        $this->assertStringNotContainsString('<script>', $parsed['html']);
        $this->assertStringNotContainsString('onclick=', $parsed['html']);
        $this->assertStringNotContainsString('javascript:', $parsed['html']);

        // Only true attachment listed (inline image excluded from attachment downloads)
        $this->assertCount(1, $parsed['attachments']);
        $this->assertSame('statement.pdf', $parsed['attachments'][0]['filename']);
        $this->assertSame('application/pdf', $parsed['attachments'][0]['mime_type']);
        $this->assertSame($attachmentBytes, $parsed['attachments'][0]['content']);
    }
}
