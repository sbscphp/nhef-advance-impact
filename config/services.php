<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | Credentials for third-party services used by the application.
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

    'sms' => [
        /*
        | SMS_MODE controls provider dispatch when security.otp_sms_dispatch_enabled is true:
        | log: message written to logs only
        | live: sent via Termii (NG) or SMS_FOREIGN_PROVIDER (foreign)
        | Fixed SMS OTP while dispatch is off: security.otp_sms_stub_code (OTP_SMS_STUB_CODE).
        */
        'foreign_provider' => env('SMS_FOREIGN_PROVIDER', 'twilio'),
        'infobip' => [
            'base_url' => env('INFOBIP_BASE_URL'),
            'api_key' => env('INFOBIP_API_KEY'),
            'sender' => env('INFOBIP_SENDER', env('APP_NAME', 'Laravel')),
        ],
        'termii' => [
            'base_url' => env('TERMII_BASE_URL'),
            'api_key' => env('TERMII_API_KEY'),
            'sender' => env('TERMII_SENDER', env('APP_NAME', 'Laravel')),
        ],
        'twilio' => [
            'account_sid' => env('TWILIO_ACCOUNT_SID'),
            'auth_token' => env('TWILIO_AUTH_TOKEN'),
            'from' => env('TWILIO_FROM'),
            'timeout' => env('TWILIO_TIMEOUT', 120),
        ],
    ],

    /*
    | PAYMENT_MODE controls gateway dispatch for pledges/donations:
    | stub: no gateway call; verify() reports immediate success (local/Postman testing)
    | log: same as stub, plus logs what would have been sent
    | live: sent via the gateway configured below (payment.default)
    */
    'payment' => [
        // Which gateway new payments are initialized with; see PaymentGatewayResolver.
        // Existing pending payments keep verifying against whichever gateway they were
        // created with, so changing this doesn't affect payments already in flight.
        'default' => env('PAYMENT_GATEWAY', 'stripe'),
    ],

    'paystack' => [
        'base_url' => env('PAYSTACK_BASE_URL', 'https://api.paystack.co'),
        'secret_key' => env('PAYSTACK_SECRET_KEY'),
        'public_key' => env('PAYSTACK_PUBLIC_KEY'),
        // embedded: donor pays in-app via Paystack Inline (access_code/public_key).
        // hosted: donor is redirected to a Paystack Checkout page (authorization_url).
        'checkout_mode' => env('PAYSTACK_CHECKOUT_MODE', 'embedded'),
    ],

    'stripe' => [
        'base_url' => env('STRIPE_BASE_URL', 'https://api.stripe.com'),
        'secret_key' => env('STRIPE_SECRET'),
        'publishable_key' => env('STRIPE_PUBLISHABLE_KEY'),
        'webhook_secret' => env('STRIPE_WEBHOOK_SECRET'),
        // embedded: donor pays in-app via Stripe Elements (client_secret/publishable_key).
        // hosted: donor is redirected to a Stripe Checkout page (authorization_url), same as Paystack.
        'checkout_mode' => env('STRIPE_CHECKOUT_MODE', 'embedded'),
    ],

    'research' => [
        // Which ResearchSearchProviderInterface implementation runs research searches: tavily | exa.
        'search_provider' => env('RESEARCH_SEARCH_PROVIDER', 'tavily'),
        'max_results' => (int) env('RESEARCH_MAX_RESULTS', 10),
        'daily_run_limit_per_admin' => (int) env('RESEARCH_DAILY_RUN_LIMIT_PER_ADMIN', 30),
        'timeout_seconds' => (int) env('RESEARCH_SEARCH_TIMEOUT_SECONDS', 60),
        'max_content_characters' => (int) env('RESEARCH_MAX_CONTENT_CHARACTERS', 20000),
        'tavily' => [
            'base_url' => env('TAVILY_BASE_URL', 'https://api.tavily.com'),
            'api_key' => env('TAVILY_API_KEY'),
            'search_depth' => env('TAVILY_SEARCH_DEPTH', 'basic'),
        ],
        'exa' => [
            'base_url' => env('EXA_BASE_URL', 'https://api.exa.ai'),
            'api_key' => env('EXA_API_KEY'),
        ],
    ],

];
