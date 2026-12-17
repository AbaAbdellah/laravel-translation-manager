<?php

return [
    /*
    |--------------------------------------------------------------------------
    | OpenAI Configuration
    |--------------------------------------------------------------------------
    |
    | Configure the OpenAI API settings for automatic translations.
    | Supports ALL OpenAI models including paid premium versions.
    |
    | Recommended models:
    | - gpt-4o-mini: Fast, affordable, great quality (default)
    | - gpt-4o: Best quality/speed balance
    | - gpt-4-turbo: Premium quality, cost-effective
    | - gpt-4: Highest quality (most expensive)
    | - gpt-3.5-turbo: Fastest, cheapest (lower quality)
    |
    | Set OPENAI_API_KEY and optionally OPENAI_MODEL in your .env file.
    |
    */
    'openai' => [
        'api_key' => env('OPENAI_API_KEY'),
        'organization' => env('OPENAI_ORGANIZATION'),
        'model' => env('OPENAI_MODEL', 'gpt-4o-mini'),
        'max_tokens' => env('OPENAI_MAX_TOKENS', 150),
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
        ['code' => 'en', 'name' => 'English', 'flag' => 'us', 'is_active' => true],
        ['code' => 'fr', 'name' => 'Français', 'flag' => 'fr', 'is_active' => false],
        ['code' => 'ar', 'name' => 'العربية', 'flag' => 'sa', 'is_active' => false],
        ['code' => 'es', 'name' => 'Español', 'flag' => 'es', 'is_active' => false],
        ['code' => 'de', 'name' => 'Deutsch', 'flag' => 'de', 'is_active' => false],
        ['code' => 'it', 'name' => 'Italiano', 'flag' => 'it', 'is_active' => false],
        ['code' => 'pt', 'name' => 'Português', 'flag' => 'pt', 'is_active' => false],
        ['code' => 'ru', 'name' => 'Русский', 'flag' => 'ru', 'is_active' => false],
        ['code' => 'zh', 'name' => '中文', 'flag' => 'cn', 'is_active' => false],
        ['code' => 'ja', 'name' => '日本語', 'flag' => 'jp', 'is_active' => false],
        ['code' => 'ko', 'name' => '한국어', 'flag' => 'kr', 'is_active' => false],
        ['code' => 'hi', 'name' => 'हिन्दी', 'flag' => 'in', 'is_active' => false],
        ['code' => 'nl', 'name' => 'Nederlands', 'flag' => 'nl', 'is_active' => false],
        ['code' => 'pl', 'name' => 'Polski', 'flag' => 'pl', 'is_active' => false],
        ['code' => 'tr', 'name' => 'Türkçe', 'flag' => 'tr', 'is_active' => false],
        ['code' => 'sv', 'name' => 'Svenska', 'flag' => 'se', 'is_active' => false],
        ['code' => 'no', 'name' => 'Norsk', 'flag' => 'no', 'is_active' => false],
        ['code' => 'da', 'name' => 'Dansk', 'flag' => 'dk', 'is_active' => false],
        ['code' => 'fi', 'name' => 'Suomi', 'flag' => 'fi', 'is_active' => false],
        ['code' => 'cs', 'name' => 'Čeština', 'flag' => 'cz', 'is_active' => false],
        ['code' => 'el', 'name' => 'Ελληνικά', 'flag' => 'gr', 'is_active' => false],
        ['code' => 'he', 'name' => 'עברית', 'flag' => 'il', 'is_active' => false],
        ['code' => 'th', 'name' => 'ไทย', 'flag' => 'th', 'is_active' => false],
        ['code' => 'vi', 'name' => 'Tiếng Việt', 'flag' => 'vn', 'is_active' => false],
        ['code' => 'id', 'name' => 'Bahasa Indonesia', 'flag' => 'id', 'is_active' => false],
        ['code' => 'ms', 'name' => 'Bahasa Melayu', 'flag' => 'my', 'is_active' => false],
        ['code' => 'uk', 'name' => 'Українська', 'flag' => 'ua', 'is_active' => false],
        ['code' => 'ro', 'name' => 'Română', 'flag' => 'ro', 'is_active' => false],
        ['code' => 'hu', 'name' => 'Magyar', 'flag' => 'hu', 'is_active' => false],
        ['code' => 'sk', 'name' => 'Slovenčina', 'flag' => 'sk', 'is_active' => false],
        ['code' => 'bg', 'name' => 'Български', 'flag' => 'bg', 'is_active' => false],
        ['code' => 'hr', 'name' => 'Hrvatski', 'flag' => 'hr', 'is_active' => false],
        ['code' => 'sr', 'name' => 'Српски', 'flag' => 'rs', 'is_active' => false],
        ['code' => 'sl', 'name' => 'Slovenščina', 'flag' => 'si', 'is_active' => false],
        ['code' => 'lt', 'name' => 'Lietuvių', 'flag' => 'lt', 'is_active' => false],
        ['code' => 'lv', 'name' => 'Latviešu', 'flag' => 'lv', 'is_active' => false],
        ['code' => 'et', 'name' => 'Eesti', 'flag' => 'ee', 'is_active' => false],
        ['code' => 'is', 'name' => 'Íslenska', 'flag' => 'is', 'is_active' => false],
        ['code' => 'ga', 'name' => 'Gaeilge', 'flag' => 'ie', 'is_active' => false],
        ['code' => 'mt', 'name' => 'Malti', 'flag' => 'mt', 'is_active' => false],
        ['code' => 'cy', 'name' => 'Cymraeg', 'flag' => 'gb-wls', 'is_active' => false],
        ['code' => 'sq', 'name' => 'Shqip', 'flag' => 'al', 'is_active' => false],
        ['code' => 'mk', 'name' => 'Македонски', 'flag' => 'mk', 'is_active' => false],
        ['code' => 'sw', 'name' => 'Kiswahili', 'flag' => 'ke', 'is_active' => false],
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
        'paths' => [
            'resources/js',
            'resources/views',
            'app/Filament',
        ],
        'patterns' => [
            '/\$t\([\'"]([^\'"]+)[\'"]\)/', // Vue i18n: $t('key')
            '/__\([\'"]([^\'"]+)[\'"]\)/',  // Laravel: __('key')
            '/@lang\([\'"]([^\'"]+)[\'"]\)/', // Blade: @lang('key')
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Translation Scopes
    |--------------------------------------------------------------------------
    |
    | Define translation scopes for better organization.
    | Available scopes: global, admin, auth, validation, messages
    |
    */
    'scopes' => [
        'global' => 'Global translations (frontend)',
        'admin' => 'Admin panel translations',
        'auth' => 'Authentication messages',
        'validation' => 'Validation messages',
        'messages' => 'User-facing messages',
    ],

    /*
    |--------------------------------------------------------------------------
    | Filament Integration
    |--------------------------------------------------------------------------
    |
    | Configure Filament-specific settings.
    |
    */
    'filament' => [
        'navigation_group' => 'Content Management',
        'navigation_sort' => 2,
    ],
];
