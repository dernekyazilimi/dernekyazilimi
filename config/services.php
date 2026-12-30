<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Mailgun, Postmark, AWS and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'mailgun' => [
        'domain' => env('MAILGUN_DOMAIN'),
        'secret' => env('MAILGUN_SECRET'),
        'endpoint' => env('MAILGUN_ENDPOINT', 'api.mailgun.net'),
        'lists_domain' => env('MAILGUN_LISTS_DOMAIN'),
    ],

    'postmark' => [
        'token' => env('POSTMARK_TOKEN'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    // NetGSM SMS API v3 (HTTPS, Bearer token; the token is fetched with the API key).
    'netgsm' => [
        'client'     => 'v3',
        'api_key'    => env('NETGSM_API_KEY'),
        'originator' => env('NETGSM_ORGINATOR'), // Sender name, exactly as registered.
        'timeout'    => 30,
    ],

    // Corvass SMS API. Keys are capitalised ("Corvass") because the
    // bahricanli/corvass package reads them verbatim.
    'Corvass' => [
        'client'     => 'http',
        'http'       => [
            'endpoint' => env('CORVASS_HTTP_ENDPOINT'),
        ],
        'username'   => env('CORVASS_USERNAME'),
        'password'   => env('CORVASS_PASSWORD'),
        'originator' => env('CORVASS_ORGINATOR'), // Sender name, exactly as registered.
        'timeout'    => 30,
    ],

    // JetSms SMS API. Keys are capitalised ("JetSms") because the
    // bmericc/jet-sms package reads them verbatim.
    'JetSms' => [
        'client'     => 'http',
        'http'       => [
            'endpoint' => env('JETSMS_HTTP_ENDPOINT', 'https://service.jetsms.com.tr/SMS-Web/HttpSmsSend'),
        ],
        'username'   => env('JETSMS_USERNAME'),
        'password'   => env('JETSMS_PASSWORD'),
        'originator' => env('JETSMS_ORGINATOR'), // Sender name, exactly as registered.
        'timeout'    => 30,
    ],

    // Human check of the public payment forms; off while either key is empty.
    'turnstile' => [
        'site_key' => env('TURNSTILE_SITE_KEY'),
        'secret_key' => env('TURNSTILE_SECRET_KEY'),
    ],

    'postfixadmin' => [
        'server' => env('POSTFIXADMIN_SERVER'),
        'username' => env('POSTFIXADMIN_USERNAME'),
        'password' => env('POSTFIXADMIN_PASSWORD'),
    ],

];
