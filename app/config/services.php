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
    // Microservicio Python (extracción de PDF + embeddings)
    'ml' => [
        'url' => env('ML_SERVICE_URL', 'http://ml:8000'),
    ],

    'postmark' => [
        'token' => env('POSTMARK_TOKEN'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'resend' => [
        'key' => env('RESEND_KEY'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],
    // Qué LLM usar para redactar respuestas: 'ollama' (local) o, más adelante, 'claude'
    'llm' => [
        'provider' => env('LLM_PROVIDER', 'ollama'),
    ],

    // Cómo decide el asistente: 'workflow' (flujo fijo: entender → buscar)
    // o 'tools' (llamado a funciones: el modelo elige las herramientas)
    'assistant' => [
        'mode' => env('ASSISTANT_MODE', 'workflow'),
    ],

    // Servidor de modelos local
    'ollama' => [
        'url' => env('OLLAMA_URL', 'http://ollama:11434'),
        'model' => env('OLLAMA_MODEL', 'qwen2.5:3b'),
        // Modelo para ENTENDER la pregunta (clasificar y reescribir). Puede ser
        // distinto, más chico y rápido, que el que redacta. Vacío = el mismo.
        'understanding_model' => env('OLLAMA_UNDERSTANDING_MODEL'),
    ],

];
