<?php

    $rawScheme = strtolower(trim((string) (env('MAIL_SCHEME') ?? env('MAIL_ENCRYPTION') ?? '')));
    $normalizedMailScheme = match ($rawScheme) {
        '', 'null' => null,
        'tls', 'starttls' => 'smtp',
        'ssl' => 'smtps',
        default => $rawScheme,
    };

    $rawFromAddress = trim((string) env('MAIL_FROM_ADDRESS', ''));
    $mailUsername = trim((string) env('MAIL_USERNAME', ''));
    $resolvedFromAddress = ($rawFromAddress !== '' && $rawFromAddress !== 'hello@example.com' && $rawFromAddress !== 'null')
        ? $rawFromAddress
        : (($mailUsername !== '' && $mailUsername !== 'null' && filter_var($mailUsername, FILTER_VALIDATE_EMAIL)) ? $mailUsername : 'hello@example.com');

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
            'scheme' => $normalizedMailScheme,
            'url' => env('MAIL_URL'),
            'host' => env('MAIL_HOST', '127.0.0.1'),
            'port' => env('MAIL_PORT', 2525),
            'username' => env('MAIL_USERNAME'),
            'password' => env('MAIL_PASSWORD'),
            'timeout' => null,
            'local_domain' => env('MAIL_EHLO_DOMAIN', parse_url(env('APP_URL', 'http://localhost'), PHP_URL_HOST)),
        ],

        'log' => [
            'transport' => 'log',
            'channel' => env('MAIL_LOG_CHANNEL'),
        ],

        'array' => [
            'transport' => 'array',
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
        'address' => $resolvedFromAddress,
        'name' => env('MAIL_FROM_NAME', 'CGV Cinemas'),
    ],

];
