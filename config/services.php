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

   'image_search' => [
    'enabled' => env('IMAGE_SEARCH_ENABLED', true),
    'url' => env('IMAGE_SEARCH_URL', 'https://api.openverse.org/v1/images/'),
    'user_agent' => env('IMAGE_SEARCH_USER_AGENT', 'TaskManagerAssistant/1.0 (contact: admin@example.com)'),
],

   'image_engine' => [
       'enabled' => env('IMAGE_ENGINE_ENABLED', true),
       'url' => env('IMAGE_ENGINE_URL', 'http://127.0.0.1:8100'),
       'timeout' => (int) env('IMAGE_ENGINE_TIMEOUT', 180),
       // Windows, engine on this PC: `php artisan serve` starts it (and Ollama), and so does a picture request that
       // finds it down (App\Services\LocalEngines, tools/start-engines.ps1)
       'autostart' => env('IMAGE_ENGINE_AUTOSTART', true),
       // The engine's word list (Stable Diffusion's tokenizer/vocab.json), to tell which words it has learned. Found
       // in the Hugging Face cache on its own; set this when the model is kept elsewhere.
       'vocab' => env('IMAGE_ENGINE_VOCAB'),
   ],

    // AI Assistant → web search (App\Services\AiAssistant\WebSearch), for what the assistant doesn't know: factual
    // questions, and things in a picture request the image engine has not learned ("jamdani", "Didot"). Only the
    // search words leave this server, and only text comes back (no AI service is used). Without a key it searches
    // Wikipedia; with a Brave Search API key (https://brave.com/search/api/) it searches the whole web.
    'web_search' => [
        'enabled' => env('WEB_SEARCH_ENABLED', true),
        'key' => env('BRAVE_SEARCH_KEY'),
        'url' => env('BRAVE_SEARCH_URL', 'https://api.search.brave.com/res/v1/web/search'),
        'wikipedia' => env('WEB_SEARCH_WIKIPEDIA', 'https://en.wikipedia.org'),
        // Wikipedia asks automated clients to say who they are; add a contact address here if you like
        'user_agent' => env('WEB_SEARCH_USER_AGENT', 'TaskManagerAssistant/1.0 (self-hosted)'),
    ],

    // Chat → Intelligence: an AI model that runs on your own machine (Ollama, https://ollama.com), so no text goes
    // to an outside AI company. Set it up with `php artisan intelligence:setup`. When it isn't reachable, the app's
    // own rule-based writer is used.
    'local_ai' => [
        'enabled' => env('LOCAL_AI_ENABLED', true),
        // Ollama on this server; or, where it can't be installed (shared hosting), on another machine of yours
        'url' => env('LOCAL_AI_URL', 'http://127.0.0.1:11434'),
        'model' => env('LOCAL_AI_MODEL', 'llama3.2:3b'),
        // Sent as "Authorization: Bearer …" to a machine that checks it (tools/ai-gateway); empty for this server
        'token' => env('LOCAL_AI_TOKEN'),
        // Seconds to wait for a message (a CPU writes roughly 10-20 words a second). Never more than PHP allows:
        // the app stops waiting in time to use its own writer instead (LocalModelWriter::secondsLeft)
        'timeout' => (int) env('LOCAL_AI_TIMEOUT', 90),
        // How long the model stays in memory after the last message, so the next one starts at once
        'keep_alive' => env('LOCAL_AI_KEEP_ALIVE', '30m'),
        // For an https URL when PHP has no CA store of its own
        'ca_bundle' => env('LOCAL_AI_CA_BUNDLE'),
    ],

    // AI Assistant → images (App\Services\AiAssistant\ImageGenerator): made by Pollinations (https://pollinations.ai),
    // an outside service, so the image prompt leaves this server. The prompt is written by the local model above.
    // Without a key: its free tier (one image every 45 seconds for this server, with a small watermark).
    // With a secret key (sk_…, from https://enter.pollinations.ai/keys): no wait, no watermark, more models.
    'image_ai' => [
        'enabled' => env('IMAGE_AI_ENABLED', true),
        'key' => env('POLLINATIONS_API_KEY'),
        // Used with a key
        'url' => env('POLLINATIONS_URL', 'https://gen.pollinations.ai'),
        // Used without a key (the free tier)
        'free_url' => env('POLLINATIONS_FREE_URL', 'https://image.pollinations.ai'),
        // With a key, the models people may pick (model id or alias => label); the first is the default
        'models' => [
            'flux' => 'Fast (FLUX schnell)',
            'zimage' => 'Sharp detail (Z-Image Turbo)',
        ],
        // Seconds to wait for one image; never more than PHP allows (ImageGenerator::secondsLeft)
        'timeout' => (int) env('IMAGE_AI_TIMEOUT', 75),
    ],

];
