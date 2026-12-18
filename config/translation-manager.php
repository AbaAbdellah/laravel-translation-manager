<?php

return [
    /*
    |--------------------------------------------------------------------------
    | OpenAI Configuration
    |--------------------------------------------------------------------------
    |
    | Configure the OpenAI API settings for automatic translations.
    | Use a Chat Completions model supporting JSON object responses.
    | Set OPENAI_API_KEY and optionally OPENAI_MODEL in your .env file.
    |
    */
    'openai' => [
        'api_key' => env('OPENAI_API_KEY'),
        'organization' => env('OPENAI_ORGANIZATION'),
        'model' => env('OPENAI_MODEL', 'gpt-4o-mini'),
        'max_tokens' => env('OPENAI_MAX_TOKENS'),
        'temperature' => env('OPENAI_TEMPERATURE', 0.3), // 0.0-2.0: lower = consistent, higher = creative
    ],

    /*
    |--------------------------------------------------------------------------
    | Queue Configuration
    |--------------------------------------------------------------------------
    |
    | Configure the queue settings for batch translation jobs.
    |
    */
    'queue' => [
        'connection' => env('TRANSLATION_QUEUE_CONNECTION'),
        'queue' => env('TRANSLATION_QUEUE_NAME'),
        'batch_size' => env('TRANSLATION_BATCH_SIZE', 15),
        'auto_translate_on_activation' => env('TRANSLATION_AUTO_ON_ACTIVATION', false),
    ],

    /*
    |--------------------------------------------------------------------------
    | Rate Limiting
    |--------------------------------------------------------------------------
    |
    | Configure rate limiting for API calls to avoid hitting OpenAI limits.
    |
    */
    'rate_limit' => [
        'enabled' => env('TRANSLATION_RATE_LIMIT_ENABLED', true),
        'delay_between_requests' => env('TRANSLATION_DELAY_MS', 1000), // milliseconds
    ],

    /*
    |--------------------------------------------------------------------------
    | Predefined Languages
    |--------------------------------------------------------------------------
    |
    | List of all supported languages with their metadata.
    | These will be seeded when running the PredefinedLanguagesSeeder.
    |
    */
    'predefined_languages' => [
        ['code' => 'en', 'name' => 'English',           'flag' => 'us', 'is_active' => true],
        ['code' => 'fr', 'name' => 'Français',          'flag' => 'fr', 'is_active' => true],
        ['code' => 'ar', 'name' => 'العربية',           'flag' => 'sa', 'is_active' => true],
        ['code' => 'es', 'name' => 'Español',           'flag' => 'es', 'is_active' => false],
        ['code' => 'de', 'name' => 'Deutsch',           'flag' => 'de', 'is_active' => false],
        ['code' => 'it', 'name' => 'Italiano',          'flag' => 'it', 'is_active' => false],
        ['code' => 'pt', 'name' => 'Português',         'flag' => 'br', 'is_active' => false],
        ['code' => 'nl', 'name' => 'Nederlands',        'flag' => 'nl', 'is_active' => false],
        ['code' => 'ru', 'name' => 'Русский',           'flag' => 'ru', 'is_active' => false],
        ['code' => 'zh', 'name' => '中文',               'flag' => 'cn', 'is_active' => false],
        ['code' => 'ja', 'name' => '日本語',             'flag' => 'jp', 'is_active' => false],
        ['code' => 'ko', 'name' => '한국어',             'flag' => 'kr', 'is_active' => false],
        ['code' => 'tr', 'name' => 'Türkçe',            'flag' => 'tr', 'is_active' => false],
        ['code' => 'pl', 'name' => 'Polski',            'flag' => 'pl', 'is_active' => false],
        ['code' => 'uk', 'name' => 'Українська',        'flag' => 'ua', 'is_active' => false],
        ['code' => 'sv', 'name' => 'Svenska',           'flag' => 'se', 'is_active' => false],
        ['code' => 'da', 'name' => 'Dansk',             'flag' => 'dk', 'is_active' => false],
        ['code' => 'fi', 'name' => 'Suomi',             'flag' => 'fi', 'is_active' => false],
        ['code' => 'no', 'name' => 'Norsk',             'flag' => 'no', 'is_active' => false],
        ['code' => 'cs', 'name' => 'Čeština',           'flag' => 'cz', 'is_active' => false],
        ['code' => 'ro', 'name' => 'Română',            'flag' => 'ro', 'is_active' => false],
        ['code' => 'hu', 'name' => 'Magyar',            'flag' => 'hu', 'is_active' => false],
        ['code' => 'el', 'name' => 'Ελληνικά',          'flag' => 'gr', 'is_active' => false],
        ['code' => 'he', 'name' => 'עברית',             'flag' => 'il', 'is_active' => false],
        ['code' => 'hi', 'name' => 'हिन्दी',              'flag' => 'in', 'is_active' => false],
        ['code' => 'bn', 'name' => 'বাংলা',              'flag' => 'bd', 'is_active' => false],
        ['code' => 'th', 'name' => 'ไทย',               'flag' => 'th', 'is_active' => false],
        ['code' => 'vi', 'name' => 'Tiếng Việt',        'flag' => 'vn', 'is_active' => false],
        ['code' => 'id', 'name' => 'Bahasa Indonesia',  'flag' => 'id', 'is_active' => false],
        ['code' => 'ms', 'name' => 'Bahasa Melayu',     'flag' => 'my', 'is_active' => false],
        ['code' => 'sw', 'name' => 'Kiswahili',         'flag' => 'ke', 'is_active' => false],
        ['code' => 'am', 'name' => 'አማርኛ',              'flag' => 'et', 'is_active' => false],
        ['code' => 'fa', 'name' => 'فارسی',             'flag' => 'ir', 'is_active' => false],
        ['code' => 'ur', 'name' => 'اردو',              'flag' => 'pk', 'is_active' => false],
        ['code' => 'tl', 'name' => 'Filipino',          'flag' => 'ph', 'is_active' => false],
        ['code' => 'bg', 'name' => 'Български',         'flag' => 'bg', 'is_active' => false],
        ['code' => 'hr', 'name' => 'Hrvatski',          'flag' => 'hr', 'is_active' => false],
        ['code' => 'sk', 'name' => 'Slovenčina',        'flag' => 'sk', 'is_active' => false],
        ['code' => 'sl', 'name' => 'Slovenščina',       'flag' => 'si', 'is_active' => false],
        ['code' => 'sr', 'name' => 'Српски',            'flag' => 'rs', 'is_active' => false],
        ['code' => 'ca', 'name' => 'Català',            'flag' => 'es', 'is_active' => false],
        ['code' => 'lt', 'name' => 'Lietuvių',          'flag' => 'lt', 'is_active' => false],
        ['code' => 'lv', 'name' => 'Latviešu',          'flag' => 'lv', 'is_active' => false],
        ['code' => 'et', 'name' => 'Eesti',             'flag' => 'ee', 'is_active' => false],
    ],

    /*
    |--------------------------------------------------------------------------
    | Scanner Configuration
    |--------------------------------------------------------------------------
    |
    | Configure paths and patterns for the translation key scanner.
    |
    */
    'scanner' => [
        'paths' => ['app', 'resources/js', 'resources/views', 'routes'],
        'patterns' => [], // Additional regular expressions with the key in capture group 1.
    ],

    'filament' => [
        'navigation_group' => 'Content Management',
        'navigation_sort' => 2,
    ],
];
