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
OPENAI_MODEL=gpt-4o-mini
```

**Supported Models:** All OpenAI models (gpt-4o-mini, gpt-4o, gpt-4-turbo, gpt-4, gpt-3.5-turbo)  
**Default:** `gpt-4o-mini` (best balance of cost and quality)  
**See README.md** for model comparison and pricing details.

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

### 3. Scan for Translation Keys

**For Simple Users (Recommended):**

1. Go to **Translations** resource in Filament admin panel
2. Click **"Scan Codebase"** button in the top right
3. Optionally enable "Auto-Translate New Keys (AI)"
4. Click **"Scan"**
5. Done! New translation keys are added to the database

**For Developers (Command Line):**

```bash
php artisan translate:scan
```

**What it scans:**
- `$t('key')` - Vue i18n syntax
- `__('key')` - Laravel translation helper
- `@lang('key')` - Blade directive

**Custom paths:** Edit `config/translation-manager.php` scanner section.

### 4. AI Translation

**For Simple Users (Recommended):**

1. Go to **Translations** resource
2. **Select** translations with missing values (or use filters)
3. Click **"AI Translate Missing"** bulk action
4. Select languages to translate
5. Translations are queued and processed in background
6. Monitor progress in real-time

**For Developers (Command Line):**

```bash
# Translate specific language
php artisan translate:ai ar

# Translate all active languages
php artisan translate:ai --all

# Force re-translate (overwrite existing)
php artisan translate:ai ar --force
```

**Queue Worker Required:**
```bash
php artisan queue:work
```

**Rate Limiting:** Enabled by default to avoid OpenAI API limits (1000ms between requests).

### 5. Manual Translation

1. Go to **Translations** resource
2. Find the key you want to translate
3. Edit the `value` column
4. Click **Save**

---

## 🔧 Configuration

Publish the config file to customize settings:

```bash
php artisan vendor:publish --tag="translation-manager-config"
```

Edit `config/translation-manager.php`:

### OpenAI Settings

```php
'openai' => [
    'model' => env('OPENAI_MODEL', 'gpt-4o-mini'),
    'max_tokens' => 150,
    'temperature' => 0.3,  // 0.0-2.0: lower = consistent, higher = creative
],
```

### Scanner Paths

Add custom paths to scan for translation keys:

```php
'scanner' => [
    'paths' => [
        'resources/js',
        'resources/views',
        'app/Filament',
        'your/custom/path',  // Add here
    ],
    'patterns' => [
        '/\$t\([\'"]([^\'"]+)[\'"]\)/',   // Vue: $t('key')
        '/__\([\'"]([^\'"]+)[\'"]\)/',    // Laravel: __('key')
        '/@lang\([\'"]([^\'"]+)[\'"]\)/', // Blade: @lang('key')
    ],
],
```

### Translation Scopes

Organize translations by context:

```php
'scopes' => [
    'global' => 'Global translations (frontend)',
    'admin' => 'Admin panel',
    'auth' => 'Authentication',
    'validation' => 'Form validation',
],
```

Filter by scope in Filament: **Translations** → **Scope** dropdown filter.

### Queue & Rate Limiting

```php
'queue' => [
    'connection' => 'database',
    'batch_size' => 50,
],

'rate_limit' => [
    'enabled' => true,
    'delay_between_requests' => 1000, // milliseconds
],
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

## 🐛 Troubleshooting

### "Bad Gateway" or Timeout Errors

**Problem:** AI translation taking too long, request times out  
**Solution:** Run queue worker for background processing

```bash
# Configure in .env
QUEUE_CONNECTION=database

# Run worker  
php artisan queue:work
```

### Missing Translations After Activating Language

**Problem:** New language shows empty translations  
**Solution:** Use **"AI Translate Missing"** bulk action in Filament

1. Go to **Translations** → Select missing translations
2. Click **"AI Translate Missing"** bulk action
3. Queue processes translations in background

### OpenAI Rate Limit Errors

**Problem:** Getting rate limited by OpenAI  
**Solution:** Increase delay in config (enabled by default)

```php
'rate_limit' => [
    'enabled' => true,
    'delay_between_requests' => 1500, // Increase from 1000 to 1500ms
],
```

### Scanner Not Finding Keys

**Problem:** "Scan Codebase" button finds 0 keys  
**Solution:** Verify scanner paths and patterns

```php
'scanner' => [
    'paths' => [
        'resources/js',      // Ensure paths exist
        'resources/views',
    ],
    'patterns' => [
        '/\$t\([\'"]([^\'"]+)[\'"]\)/',   // Vue
        '/__\([\'"]([^\'"]+)[\'"]\)/',    // Laravel
    ],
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
