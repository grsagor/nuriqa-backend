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

    'postmark' => [
        'key' => env('POSTMARK_API_KEY'),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    'stripe' => [
        'key' => env('STRIPE_KEY'),
        'secret' => env('STRIPE_SECRET'),
        'webhook_secret' => env('STRIPE_WEBHOOK_SECRET'),
    ],

    'paypal' => [
        'base_url' => env('PAYPAL_BASE_URL', 'https://api-m.sandbox.paypal.com'),
        'client_id' => env('PAYPAL_CLIENT_ID'),
        'client_secret' => env('PAYPAL_CLIENT_SECRET'),
    ],

    'evri' => [
        'client_id' => env('EVRI_CLIENT_NUMBER', '10917'),
        'client_name' => env('EVRI_CLIENT_NAME', 'Nuriqa'),
        'child_client_id' => env('EVRI_CHILD_CLIENT_ID'),

        // Routing API (booking and labels): XML with Basic auth, approved IP addresses only.
        // Test: sit.hermes-europe.co.uk. Live: www.hermes-europe.co.uk.
        'routing_url' => env('EVRI_ROUTING_URL', 'https://sit.hermes-europe.co.uk/routing/service/rest/v4'),
        'routing_username' => env('EVRI_USERNAME'),
        'routing_password' => env('EVRI_PASSWORD'),

        // Tracking API: OAuth token plus API key.
        'tracking_token_url' => env('EVRI_TRACKING_TOKEN_URL', 'https://hermes-client-integration-prod.eu.auth0.com/oauth/token'),
        'tracking_audience' => env('EVRI_TRACKING_AUDIENCE', 'client-tracking-api'),
        'tracking_url' => env('EVRI_TRACKING_URL', 'https://api.hermesworld.co.uk/client-tracking-api/v1'),
        'auth_id' => env('EVRI_AUTH_ID'),
        'auth_secret' => env('EVRI_AUTH_SECRET'),
        'api_key' => env('EVRI_API_KEY'),

        'storage_disk' => env('EVRI_STORAGE_DISK', 'public'),
        'webhook_secret' => env('EVRI_WEBHOOK_SECRET'),
    ],

    'photoroom' => [
        'api_key' => env('PHOTOROOM_API_KEY'),
        'url' => env('PHOTOROOM_API_URL', 'https://image-api.photoroom.com/v2/edit'),
    ],

    'twilio' => [
        'sid' => env('TWILIO_ACCOUNT_SID'),
        'token' => env('TWILIO_AUTH_TOKEN'),
        'from' => env('TWILIO_FROM_NUMBER'),
        'messaging_service_sid' => env('TWILIO_MESSAGING_SERVICE_SID'),
    ],

    'firebase' => [
        // Public project ID only — enough to verify Google/Apple ID tokens (no service account JSON).
        'project_id' => env('FIREBASE_PROJECT_ID'),
    ],

];
