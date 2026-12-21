<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Super Admin Dedicated Mailbox Credentials
    |--------------------------------------------------------------------------
    |
    | Separate from the global transactional MAIL_* settings so Super Admin
    | can manage the dedicated contact@paamcos.in inbox and send replies
    | independently without altering system notification mail delivery.
    |
    */

    'username' => env('SUPERADMIN_MAIL_USERNAME', ''),

    'password' => env('SUPERADMIN_MAIL_PASSWORD', ''),

    'from' => [
        'address' => env('SUPERADMIN_MAIL_FROM_ADDRESS', env('SUPERADMIN_MAIL_USERNAME', '')),
        'name' => env('SUPERADMIN_MAIL_FROM_NAME', env('APP_NAME', 'PAAMCOS')),
    ],

    'imap' => [
        'host' => env('SUPERADMIN_MAIL_IMAP_HOST', env('SUPERADMIN_MAIL_HOST', 'mail.paamcos.in')),
        'port' => (int) env('SUPERADMIN_MAIL_IMAP_PORT', 993),
        'encryption' => env('SUPERADMIN_MAIL_IMAP_ENCRYPTION', 'ssl'),
        'timeout' => (int) env('SUPERADMIN_MAIL_TIMEOUT', 15),
        'validate_cert' => (bool) env('SUPERADMIN_MAIL_VALIDATE_CERT', true),
    ],

    'smtp' => [
        'host' => env('SUPERADMIN_MAIL_HOST', 'mail.paamcos.in'),
        'port' => (int) env('SUPERADMIN_MAIL_SMTP_PORT', 465),
        'scheme' => env('SUPERADMIN_MAIL_SMTP_SCHEME', 'smtps'),
    ],

    'folders' => [
        'inbox' => 'INBOX',
        'starred' => 'INBOX',
        'sent' => 'INBOX.Sent',
        'drafts' => 'INBOX.Drafts',
        'archive' => 'INBOX.Archive',
        'spam' => 'INBOX.spam',
        'trash' => 'INBOX.Trash',
    ],

    'per_page' => 25,

];
