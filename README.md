# Laravel Translation Manager

[![Latest Version on Packagist](https://img.shields.io/packagist/v/abaabdellah/laravel-translation-manager.svg?style=flat-square)](https://packagist.org/packages/abaabdellah/laravel-translation-manager)
[![Total Downloads](https://img.shields.io/packagist/dt/abaabdellah/laravel-translation-manager.svg?style=flat-square)](https://packagist.org/packages/abaabdellah/laravel-translation-manager)
[![License](https://img.shields.io/packagist/l/abaabdellah/laravel-translation-manager.svg?style=flat-square)](https://packagist.org/packages/abaabdellah/laravel-translation-manager)

A comprehensive AI-powered translation management system for Laravel applications with Filament admin panel integration.

## ✨ Features

- ✅ **Database-backed translations** with JSON column storage for optimal performance
- ✅ **AI translation** via OpenAI GPT-4 with automatic batch processing
- ✅ **Filament admin panel** for easy translation management
- ✅ **Queue-based batch translation** to prevent timeouts
- ✅ **44 predefined world languages** ready to activate
- ✅ **Codebase scanner** to find translation keys in Vue, Blade, and PHP files
- ✅ **Scope separation** (global, admin, auth, validation, etc.)
- ✅ **Rate limiting** to avoid API throttling
- ✅ **Export/import** JSON translation files
- ✅ **Observer pattern** for automatic cache management

## 📋 Requirements

- PHP 8.2 or higher
- Laravel 11.x or 12.x
- Filament 4.x
- OpenAI API Key (for AI translations)

## 📦 Installation

```bash
composer require abaabdellah/laravel-translation-manager
```

Install the package:

```bash
php artisan translation-manager:install
```

This will publish configuration, migrations, and run database setup.

**📖 For detailed installation and configuration, see [INSTALLATION.md](INSTALLATION.md)**

## 🎯 Quick Start

### 1. Configure OpenAI

Add to your `.env`:
```env
OPENAI_API_KEY=your-api-key-here
OPENAI_MODEL=gpt-4o-mini
```

### 2. Seed Languages

```bash
php artisan db:seed --class="AbaAbdellah\TranslationManager\Database\Seeders\PredefinedLanguagesSeeder"
```

### 3. Access Admin Panel

Navigate to `/admin` (or your Filament path) and you'll see:
- **Languages** resource - Toggle active languages
- **Translations** resource - Manage translation keys

### 4. Scan Your Codebase

```bash
php artisan translate:scan
```

Finds all translation keys in your code: `$t('key')`, `__('key')`, `@lang('key')`

### 5. AI Translate

**Option A: Artisan Command**
```bash
# Translate missing keys for French
php artisan translate:ai fr

# Translate for all active languages
php artisan translate:ai --all

# Force re-translate (overwrite existing)
php artisan translate:ai fr --force
```

**Option B: Filament Bulk Action**
1. Go to **Translations** resource
2. Select translations with missing values
3. Click **AI Translate Missing**
4. Translations queued for background processing

## 🏗️ Architecture

### Database Schema

#### Languages Table
```php
id          // Auto-increment
code        // 'en', 'fr', 'ar', etc. (unique)
name        // 'English', 'Français', 'العربية'
flag        // 'us', 'fr', 'sa' (country code for flag icon)
is_active   // Toggle language on/off
timestamps
```

#### Translations Table (JSON Column Approach)
```php
id          // Auto-increment
key         // 'home.welcome', 'nav.about' (unique)
value       // JSON: {"en": "Welcome", "fr": "Bienvenue", "ar": "مرحبا"}
scope       // 'global', 'admin', 'auth', 'validation'
timestamps
```

### Why JSON Column?

**❌ Previous Approach (Pivot Table):**
```
translations: id | key | scope
language_translation: language_id | translation_id | value

410 keys × 3 languages = 1,230 rows!
```

**✅ Current Approach (JSON Column):**
```
translations: id | key | value (JSON) | scope

410 keys = 410 rows (regardless of language count)
```

**Benefits:**
- 🚀 **67% fewer database rows**
- ⚡ **Single query instead of joins**
- 🎨 **Perfect for frontend** (Inertia.js shares entire object)
- 📦 **Easier to cache and serialize**
- 🔄 **Simpler queries**: `Translation::all()->mapWithKeys(...)`

Inspired by [Spatie's laravel-translation-loader](https://github.com/spatie/laravel-translation-loader) approach.

## 📚 Usage

### Frontend Integration (Inertia + Vue)

**In `HandleInertiaRequests.php`:**
```php
use AbaAbdellah\TranslationManager\Models\Translation;
use AbaAbdellah\TranslationManager\Models\Language;

public function share(Request $request): array
{
    return [
        ...parent::share($request),
        'translations' => Translation::all()->mapWithKeys(fn($t) => 
            [$t->key => $t->value]
        ),
        'available_locales' => Language::where('is_active', true)
            ->get()
            ->mapWithKeys(fn($lang) => [
                $lang->code => [
                    'label' => $lang->name,
                    'flag' => $lang->flag,
                    'code' => $lang->code,
                ],
            ]),
    ];
}
```

**In Vue Components:**
```vue
<template>
  <h1>{{ $t('home.welcome') }}</h1>
  <p>{{ $t('home.description') }}</p>
</template>
```

### Blade Templates

```blade
{{ __('home.welcome') }}

@lang('home.description')
```

### Artisan Commands

```bash
# Scan codebase for translation keys
php artisan translate:scan

# AI translate for a specific language
php artisan translate:ai fr

# AI translate for all active languages
php artisan translate:ai --all

# Force re-translate (overwrite existing translations)
php artisan translate:ai fr --force
```

## 📦 Package Structure

```
laravel-translation-manager/
├── config/
│   └── translation-manager.php          # Configuration
├── database/
│   ├── migrations/
│   │   ├── create_languages_table.php
│   │   └── create_translations_table.php
│   └── seeders/
│       └── PredefinedLanguagesSeeder.php # 44 world languages
├── src/
│   ├── Console/Commands/
│   │   └── TranslateCommand.php          # Artisan commands
│   ├── Filament/Resources/
│   │   ├── Languages/                    # Language management UI
│   │   └── Translations/                 # Translation management UI
│   ├── Jobs/
│   │   └── BatchTranslateMissingKeys.php # Queue job for batch AI translation
│   ├── Models/
│   │   ├── Language.php
│   │   └── Translation.php
│   ├── Observers/
│   │   ├── LanguageObserver.php          # Auto-translate on activation
│   │   └── TranslationObserver.php       # Cache clearing
│   ├── Services/
│   │   ├── TranslationAiService.php      # OpenAI integration
│   │   ├── TranslationFileService.php    # JSON export/import
│   │   └── TranslationScannerService.php # Codebase scanner
│   └── TranslationManagerServiceProvider.php
├── INSTALLATION.md                        # Detailed setup guide
├── LICENSE                                # MIT License
└── README.md                              # This file
```

## ⚙️ Configuration

Publish the config file:

```bash
php artisan vendor:publish --tag="translation-manager-config"
```

Edit `config/translation-manager.php`:

```php
return [
    'openai' => [
        'model' => 'gpt-4o-mini',
        'max_tokens' => 150,
        'temperature' => 0.3,
    ],
    
    'queue' => [
        'connection' => 'database',
        'batch_size' => 50,
    ],
    
    'rate_limit' => [
        'enabled' => true,
        'delay_between_requests' => 1000, // ms
    ],
    
    'scanner' => [
        'paths' => [
            'resources/js',
            'resources/views',
            'app/Filament',
        ],
        'patterns' => [
            '/\$t\([\'"]([^\'"]+)[\'"]\)/',   // Vue: $t('key')
            '/__\([\'"]([^\'"]+)[\'"]\)/',    // Laravel: __('key')
            '/@lang\([\'"]([^\'"]+)[\'"]\)/', // Blade: @lang('key')
        ],
    ],
];
```

## 📊 Comparison

| Feature | This Package | JSON Files |
|---------|--------------|------------|
| AI Translation | ✅ Built-in (OpenAI) | ❌ Manual |
| Admin UI | ✅ Filament Panel | ❌ None |
| Storage | ✅ Database (JSON column) | ❌ File-based |
| Scope Support | ✅ Yes | ❌ Limited |
| Scanner | ✅ Automatic | ❌ Manual |
| Queue | ✅ Background processing | ❌ N/A |
| Language Toggle | ✅ One-click | ❌ Config edit |
| Team Collaboration | ✅ Easy | ❌ Git conflicts |

**Use this package when:**
- Managing 5+ languages
- Need AI translation
- Want admin panel for non-developers
- Large translation datasets (500+ keys)
- Team collaboration required

**Use simple JSON files when:**
- 2-3 languages only
- Small projects (<100 keys)
- Manual translation preferred
- No admin panel needed

## 🐛 Troubleshooting

See [INSTALLATION.md](INSTALLATION.md#-troubleshooting) for common issues and solutions.

## 🤝 Contributing

Contributions are welcome! Please:
1. Fork the repository
2. Create a feature branch
3. Commit your changes
4. Push to the branch
5. Open a Pull Request

## 🔒 Security

If you discover security vulnerabilities, please email **contact@abaabdellah.com** instead of using the issue tracker.

## 📝 Changelog

See [CHANGELOG.md](CHANGELOG.md) for version history.

## 📄 License

The MIT License (MIT). See [License File](LICENSE) for details.

## ⭐ Credits

- **Author**: [Aba Abdellah](https://github.com/abaabdellah)
- **Powered by**: [Laravel](https://laravel.com) • [Filament](https://filamentphp.com) • [OpenAI](https://openai.com)
- **Inspired by**: [Spatie Laravel Translation Loader](https://github.com/spatie/laravel-translation-loader)

---

**⭐ If you find this package helpful, please star the repository!**

## Features

- ✅ Database-backed translation storage (JSON column per key)
- ✅ AI translation via OpenAI GPT
- ✅ Filament admin panel for managing translations
- ✅ Queue-based batch translation
- ✅ Support for 44 world languages
- ✅ Scanner to find translation keys in codebase
- ✅ Export/import to/from JSON files
- ✅ Scope separation (user vs system translations)

## Architecture

### Database Schema

**translations table:**
```
- id
- key (unique)
- key_group
- scope ('user' or 'system')
- text (JSON: {"en": "...", "fr": "...", "ar": "..."})
- timestamps
```

**languages table:**
```
- id
- code (unique)
- name
- flag
- is_active
- is_default
- timestamps
```

### Key Components

**Services:**
- `TranslationScannerService.php` - Scans codebase for __(), trans() calls
- `TranslationAiService.php` - OpenAI integration with rate limiting
- `TranslationFileService.php` - Exports translations to lang/*.json files

**Jobs:**
- `BatchTranslateMissingKeys.php` - Queue job for AI batch translation

**Commands:**
- `TranslateCommand.php` - Artisan command for translation management

**Filament Resources:**
- `TranslationResource` - Admin UI for managing translations
- `LanguageResource` - Admin UI for language activation

**Models:**
- `Translation.php` - Translation model with JSON cast
- `Language.php` - Language model

**Observers:**
- `TranslationObserver.php` - Clears cache on translation changes
- `LanguageObserver.php` - Auto-triggers translation on language activation

## Usage (If Re-implementing)

### 1. Migrations

Run the migrations in `database/migrations/`:
- Creates `languages` table
- Creates `translations` table with JSON column

### 2. Configuration

Add to `.env`:
```env
OPENAI_API_KEY=your-key
OPENAI_ORGANIZATION=your-org
```

### 3. Register Observers

In `AppServiceProvider`:
```php
Translation::observe(TranslationObserver::class);
Language::observe(LanguageObserver::class);
```

### 4. Commands

```bash
# Scan codebase for translation keys
php artisan translations:scan

# Check translation status
php artisan translations:manage status

# Export to JSON files
php artisan translations:publish
```

### 5. Queue Worker

```bash
php artisan queue:work
```

### 6. Activate Languages

Go to Filament admin → Languages → Toggle language ON → Auto-translates!

## Migration to Package

To convert this to a proper Laravel package:

1. Move to `packages/translation-manager/`
2. Create `composer.json` with package definition
3. Add service provider: `TranslationManagerServiceProvider.php`
4. Publish migrations, config, views
5. Register Filament plugin

## Why Archived?

This approach was too complex for the current project needs. The project reverted to:
- Simple 3-language support (EN, FR, AR)
- Static language files (`lang/*.json`)
- No database translations
- No AI translation

## Date Archived

February 11, 2026

## Original Implementation

Check git history for full implementation details and evolution of this module.
