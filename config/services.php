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

    'google' => [
        'client_id' => env('GOOGLE_CLIENT_ID'),
        'client_secret' => env('GOOGLE_CLIENT_SECRET'),
        'redirect' => env('GOOGLE_REDIRECT_URI', '/auth/google/callback'),
    ],

    // The key can also be set in System Settings.
    'anthropic' => [
        'key' => env('ANTHROPIC_API_KEY'),
        'model' => env('ANTHROPIC_MODEL', 'claude-opus-5-5'),
    ],

    // provider: anthropic, gemini, openrouter, groq, deepseek or custom. System Settings can change it.
    'ai' => [
        'provider' => env('AI_PROVIDER', 'anthropic'),
        'model' => env('AI_MODEL'),
        'base_url' => env('AI_BASE_URL'),
        'max_tokens' => env('AI_MAX_TOKENS', 8192),
        // Draws featured images with the Gemini key, whichever AI writes. Not in Gemini's free tier.
        'image_model' => env('GEMINI_IMAGE_MODEL', 'gemini-nano-banana-3'),
        'keys' => [
            'gemini' => env('GEMINI_API_KEY'),
            'openrouter' => env('OPENROUTER_API_KEY'),
            'groq' => env('GROQ_API_KEY'),
            'deepseek' => env('DEEPSEEK_API_KEY'),
            'custom' => env('AI_API_KEY'),
        ],
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

];
