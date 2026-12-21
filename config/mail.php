<?php

$resolveEhloDomain = static function (?string $fallbackEmail): string {
    $configured = trim((string) env('MAIL_EHLO_DOMAIN', ''));
    if ($configured !== '') {
        return $configured;
    }

    $appHost = parse_url((string) env('APP_URL', ''), PHP_URL_HOST);
    if (is_string($appHost) && $appHost !== '' && ! in_array(strtolower($appHost), ['localhost', '127.0.0.1', '::1'], true) && str_contains($appHost, '.')) {
        return $appHost;
    }

    $email = trim((string) $fallbackEmail);
    if (str_contains($email, '@')) {
        $domain = substr(strrchr($email, '@'), 1);
        if ($domain !== '' && ! in_array(strtolower($domain), ['localhost', 'example.com'], true)) {
            return $domain;
        }
    }

    return 'localhost';
};

return [

    /*
    |--------------------------------------------------------------------------
    | Default Mailer
    |--------------------------------------------------------------------------
    |
    | This option controls the default mailer that is used to send all email
    | messages unless another mailer is explicitly specified when sending
    | the message. All additional mailers can be configured within the
    | "mailers" array. Examples of each type of mailer are provided.
    |
    */

    'default' => env('MAIL_MAILER', 'log'),

    /*
    |--------------------------------------------------------------------------
    | Mailer Configurations
    |--------------------------------------------------------------------------
    |
    | Here you may configure all of the mailers used by your application plus
    | their respective settings. Several examples have been configured for
    | you and you are free to add your own as your application requires.
    |
    | Laravel supports a variety of mail "transport" drivers that can be used
    | when delivering an email. You may specify which one you're using for
    | your mailers below. You may also add additional mailers if needed.
    |
    | Supported: "smtp", "sendmail", "mailgun", "ses", "ses-v2",
    |            "postmark", "resend", "log", "array",
    |            "failover", "roundrobin"
    |
    */

    'mailers' => [

        'smtp' => [
            'transport' => 'smtp',
            'scheme' => env('MAIL_SCHEME'),
            'url' => env('MAIL_URL'),
            'host' => env('MAIL_HOST', '127.0.0.1'),
            'port' => env('MAIL_PORT', 2525),
            'username' => env('MAIL_USERNAME'),
            'password' => env('MAIL_PASSWORD'),
            'timeout' => null,
            'local_domain' => $resolveEhloDomain(env('MAIL_FROM_ADDRESS')),
        ],

        'superadmin' => [
            'transport' => 'smtp',
            'scheme' => env('SUPERADMIN_MAIL_SMTP_SCHEME', 'smtps'),
            'host' => env('SUPERADMIN_MAIL_HOST', 'mail.paamcos.in'),
            'port' => env('SUPERADMIN_MAIL_SMTP_PORT', 465),
            'username' => env('SUPERADMIN_MAIL_USERNAME'),
            'password' => env('SUPERADMIN_MAIL_PASSWORD'),
            'timeout' => env('SUPERADMIN_MAIL_TIMEOUT', 15),
            'local_domain' => $resolveEhloDomain(env('SUPERADMIN_MAIL_FROM_ADDRESS', env('SUPERADMIN_MAIL_USERNAME'))),
        ],

        'ses' => [
            'transport' => 'ses',
        ],

        'postmark' => [
            'transport' => 'postmark',
            // 'message_stream_id' => env('POSTMARK_MESSAGE_STREAM_ID'),
            // 'client' => [
            //     'timeout' => 5,
            // ],
        ],

        'resend' => [
            'transport' => 'resend',
        ],

        'sendmail' => [
            'transport' => 'sendmail',
            'path' => env('MAIL_SENDMAIL_PATH', '/usr/sbin/sendmail -bs -i'),
        ],

        'log' => [
            'transport' => 'log',
            'channel' => env('MAIL_LOG_CHANNEL'),
        ],

        'array' => [
            'transport' => 'array',
        ],

        'failover' => [
            'transport' => 'failover',
            'mailers' => [
                'smtp',
                'log',
            ],
            'retry_after' => 60,
        ],

        'roundrobin' => [
            'transport' => 'roundrobin',
            'mailers' => [
                'ses',
                'postmark',
            ],
            'retry_after' => 60,
        ],

    ],

    /*
    |--------------------------------------------------------------------------
    | Global "From" Address
    |--------------------------------------------------------------------------
    |
    | You may wish for all emails sent by your application to be sent from
    | the same address. Here you may specify a name and address that is
    | used globally for all emails that are sent by your application.
    |
    */

    'from' => [
        'address' => env('MAIL_FROM_ADDRESS', 'hello@example.com'),
        'name' => env('MAIL_FROM_NAME', env('APP_NAME', 'Laravel')),
    ],

    'reply_to' => [
        'address' => env('MAIL_REPLY_TO_ADDRESS', env('MAIL_FROM_ADDRESS', 'hello@example.com')),
        'name' => env('MAIL_REPLY_TO_NAME', env('MAIL_FROM_NAME', env('APP_NAME', 'Laravel'))),
    ],

];
