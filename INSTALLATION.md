# Laravel Translation Manager - Installation Guide

## 🚀 Quick Start

### Requirements

- PHP 8.2+
- Laravel 11.x or 12.x
- Filament 4.x
- OpenAI API Key

### Installation

1. **Install via Composer**

```bash
composer require abaabdellah/laravel-translation-manager
```

2. **Install the package**

```bash
php artisan translation-manager:install
```

This command will:
- Publish configuration file
- Publish and run migrations
- Create `languages` and `translations` tables

3. **Configure OpenAI API**

Add your OpenAI API key to `.env`:

```env
OPENAI_API_KEY=your-api-key-here
OPENAI_MODEL=gpt-4o-mini # Default model
```

4. **Configure Queue** (Recommended)

The package uses queued jobs for batch translations. Configure your queue:

```env
QUEUE_CONNECTION=database
TRANSLATION_QUEUE_CONNECTION=database
TRANSLATION_BATCH_SIZE=50
```

Then run the queue worker:

```bash
php artisan queue:work
```

5. **Seed Predefined Languages**

```bash
php artisan db:seed --class="AbaAbdellah\TranslationManager\Database\Seeders\PredefinedLanguagesSeeder"
```

This will add 44 predefined languages to your database (all inactive by default except English).

---

## 📋 Configuration

### Publish Configuration (Optional)

```bash
php artisan vendor:publish --tag="translation-manager-config"
```

Edit `config/translation-manager.php` to customize:

- OpenAI settings (model, temperature, max tokens)
- Queue configuration
- Rate limiting
- Predefined languages
- Scanner paths and patterns
- Translation scopes
- Filament navigation

### Publish Migrations (Optional)

```bash
php artisan vendor:publish --tag="translation-manager-migrations"
```

---

## 🎯 Basic Usage

### 1. Access Filament Admin Panel

Navigate to your Filament panel (e.g., `/admin`) and you'll see two new resources:

- **Languages** - Manage active languages
- **Translations** - Manage translation keys and values

### 2. Activate Languages

1. Go to **Languages** resource
2. Toggle **Is Active** for languages you want to enable
3. The system will automatically create translation records for all existing keys

### 3. Scan Your Codebase

Use the artisan command to find translation keys in your code:

```bash
php artisan translate:scan
```

This will scan your Vue files, Blade templates, and PHP files for:
- `$t('key')` - Vue i18n syntax
- `__('key')` - Laravel translation helper
- `@lang('key')` - Blade directive

### 4. AI Translation

#### Option A: Bulk Action (Recommended)

1. Go to **Translations** resource
2. Select translations with missing values
3. Click **AI Translate Missing** bulk action
4. Translations will be queued and processed in background

#### Option B: Artisan Command

```bash
# Translate missing keys for a specific language
php artisan translate:ai fr

# Translate missing keys for all languages
php artisan translate:ai --all

# Force re-translate all keys (overwrite existing)
php artisan translate:ai fr --force
```

### 5. Manual Translation

1. Go to **Translations** resource
2. Find the key you want to translate
3. Edit the `value` column
4. Click **Save**

---

## 🔧 Advanced Configuration

### Custom Scanner Paths

Edit `config/translation-manager.php`:

```php
'scanner' => [
    'paths' => [
        'resources/js',
        'resources/views',
        'app/Filament',
        'your/custom/path', // Add your paths
    ],
    'patterns' => [
        '/\$t\([\'"]([^\'"]+)[\'"]\)/',
        '/__\([\'"]([^\'"]+)[\'"]\)/',
        '/your-custom-pattern/', // Add your patterns
    ],
],
```

### Translation Scopes

Organize translations by scope:

```php
'scopes' => [
    'global' => 'Global translations (frontend)',
    'admin' => 'Admin panel translations',
    'auth' => 'Authentication messages',
    'validation' => 'Validation messages',
    'your-scope' => 'Your custom scope',
],
```

Filter by scope in Filament:

1. Go to **Translations** resource
2. Use **Scope** filter dropdown
3. Select your scope

### Rate Limiting

Avoid hitting OpenAI API limits:

```php
'rate_limit' => [
    'enabled' => true,
    'delay_between_requests' => 1000, // milliseconds
],
```

---

## 🏗️ Database Structure

### Languages Table

```sql
id          BIGINT AUTO_INCREMENT
code        VARCHAR(10) UNIQUE (e.g., 'en', 'fr')
name        VARCHAR(255) (e.g., 'English', 'Français')
flag        VARCHAR(10) (e.g., 'us', 'fr')
is_active   BOOLEAN DEFAULT FALSE
created_at  TIMESTAMP
updated_at  TIMESTAMP
```

### Translations Table

```sql
id          BIGINT AUTO_INCREMENT
key         VARCHAR(255) (e.g., 'home.welcome')
value       JSON (e.g., {"en": "Welcome", "fr": "Bienvenue"})
scope       VARCHAR(50) DEFAULT 'global'
created_at  TIMESTAMP
updated_at  TIMESTAMP

UNIQUE INDEX(key, scope)
```

---

## 🔌 Frontend Integration

### Laravel + Inertia.js + Vue

Update `HandleInertiaRequests` middleware:

```php
use AbaAbdellah\TranslationManager\Models\Translation;
use AbaAbdellah\TranslationManager\Models\Language;

public function share(Request $request): array
{
    return [
        ...parent::share($request),
        'translations' => Translation::all()->mapWithKeys(function ($translation) {
            return [$translation->key => $translation->value];
        }),
        'available_locales' => Language::where('is_active', true)
            ->get()
            ->mapWithKeys(function ($language) {
                return [
                    $language->code => [
                        'label' => $language->name,
                        'flag' => $language->flag,
                        'code' => $language->code,
                    ],
                ];
            }),
    ];
}
```

Use in Vue components:

```vue
<template>
  <h1>{{ $t('home.welcome') }}</h1>
</template>
```

### Blade Templates

```blade
{{ __('home.welcome') }}

@lang('home.welcome')
```

---

## 📦 Package Structure

```
archive-translation-module/
├── config/
│   └── translation-manager.php
├── database/
│   ├── migrations/
│   │   ├── create_languages_table.php
│   │   ├── create_translations_table.php
│   │   └── add_scope_to_translations_table.php
│   └── seeders/
│       └── PredefinedLanguagesSeeder.php
└── src/
    ├── Console/Commands/
    │   └── TranslateCommand.php
    ├── Filament/Resources/
    │   ├── Languages/
    │   └── Translations/
    ├── Jobs/
    │   └── BatchTranslateMissingKeys.php
    ├── Models/
    │   ├── Language.php
    │   └── Translation.php
    ├── Observers/
    │   ├── LanguageObserver.php
    │   └── TranslationObserver.php
    ├── Services/
    │   ├── TranslationAiService.php
    │   ├── TranslationFileService.php
    │   └── TranslationScannerService.php
    └── TranslationManagerServiceProvider.php
```

---

## 🐛 Troubleshooting

### "Bad Gateway" or Timeout Errors

- **Cause**: Synchronous AI translation taking too long
- **Solution**: Use queue worker for background processing

```bash
php artisan queue:work
```

### Missing Translations After Activating Language

- **Cause**: Observer creates records, but values are null
- **Solution**: Use "AI Translate Missing" bulk action to fill values

### OpenAI Rate Limit Errors

- **Solution**: Enable rate limiting in config

```php
'rate_limit' => [
    'enabled' => true,
    'delay_between_requests' => 1000,
],
```

### Codebase Scanner Not Finding Keys

- **Solution**: Check scanner patterns match your syntax

```php
'patterns' => [
    '/\$t\([\'"]([^\'"]+)[\'"]\)/', // Vue
    '/__\([\'"]([^\'"]+)[\'"]\)/',  // Laravel
],
```

---

## 🔄 Updating

```bash
composer update abaabdellah/laravel-translation-manager
php artisan migrate
```

---

## 📄 License

MIT License. See LICENSE file for details.

---

## 🤝 Support

For issues, questions, or contributions:
- GitHub: [abaabdellah/laravel-translation-manager](https://github.com/abaabdellah/laravel-translation-manager)
- Email: contact@abaabdellah.com

---

## ⭐ Credits

Created by [Aba Abdellah](https://github.com/abaabdellah)

Powered by:
- [Laravel](https://laravel.com)
- [Filament](https://filamentphp.com)
- [OpenAI](https://openai.com)
