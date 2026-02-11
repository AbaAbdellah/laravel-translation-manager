# Laravel Translation Manager

[![Latest Version on Packagist](https://img.shields.io/packagist/v/abaabdellah/laravel-translation-manager.svg?style=flat-square)](https://packagist.org/packages/abaabdellah/laravel-translation-manager)
[![Total Downloads](https://img.shields.io/packagist/dt/abaabdellah/laravel-translation-manager.svg?style=flat-square)](https://packagist.org/packages/abaabdellah/laravel-translation-manager)
[![License](https://img.shields.io/packagist/l/abaabdellah/laravel-translation-manager.svg?style=flat-square)](https://packagist.org/packages/abaabdellah/laravel-translation-manager)

AI-powered translation management system for Laravel applications with a beautiful Filament admin panel. Manage translations visually without touching code or artisan commands.

---

## ✨ Key Features

- 🎨 **Beautiful Admin UI** - Manage everything from Filament panel (no artisan commands needed)
- 🤖 **AI Translation** - Automatic translation using OpenAI (supports all models: GPT-4, GPT-4o, GPT-3.5, etc.)
- 🔍 **Auto-Scan** - Click "Scan Codebase" button to find translation keys automatically
- 🌍 **44 Languages** - Predefined world languages ready to toggle on/off
- 📦 **JSON Column Storage** - Optimized database structure (67% fewer rows than pivot tables)
- ⚡ **Queue Support** - Background batch translation prevents timeouts
- 🎯 **Scope Organization** - Separate translations by context (global, admin, auth, etc.)
- 🔄 **Import/Export** - Sync with JSON files

---

## 📋 Requirements

- PHP 8.2+
- Laravel 11.x or 12.x
- Filament 4.x
- OpenAI API Key (for AI translations)

---

## 🚀 Quick Installation

```bash
# Install package
composer require abaabdellah/laravel-translation-manager

# Run installation
php artisan translation-manager:install

# Add to .env
OPENAI_API_KEY=your-api-key-here
```

**📖 [Read Full Installation Guide →](INSTALLATION.md)**

---

## 💡 Usage

### For Non-Technical Users

1. **Go to Admin Panel** (`/admin`)
2. **Languages** → Toggle languages ON/OFF
3. **Translations** → Click **"Scan Codebase"** button to find translation keys
4. **Select translations** → Click **"AI Translate Missing"** bulk action
5. **Done!** Translations processed in background

No artisan commands needed! Everything works from the admin UI.

### For Developers

```bash
# Scan for translation keys
php artisan translate:scan

# AI translate for specific language
php artisan translate:ai ar

# AI translate all active languages
php artisan translate:ai --all
```

**📖 [Read Full Usage Guide →](INSTALLATION.md#-basic-usage)**

---

## 🏗️ Architecture Highlights

### Why JSON Column Instead of Pivot Table?

**Traditional Pivot Table Approach:**
```
410 keys × 3 languages = 1,230 database rows
Requires complex joins for every query
```

**Our JSON Column Approach:**
```
410 keys = 410 rows (regardless of language count)  
Single query, no joins needed
```

**Benefits:**
- ⚡ **67% fewer database rows**
- 🚀 **Single query** instead of joins
- 📦 **Perfect for frontend** (JSON ready for Inertia/Vue)
- 💾 **Easier caching** and serialization

Inspired by [Spatie's translation-loader](https://github.com/spatie/laravel-translation-loader).

### Database Schema

```php
// Languages Table
id, code, name, flag, is_active, timestamps

// Translations Table  
id, key, value (JSON), scope, timestamps
value = {"en": "Welcome", "fr": "Bienvenue", "ar": "مرحبا"}
```

---

## 🎨 Filament UI Features

### Simple User Interface

- **Scan Codebase** button - One click to find all translation keys
- **AI Translate** bulk action - Select multiple translations and auto-translate
- **Toggle Languages** - Activate/deactivate languages without code
- **Filter by Scope** - Organize translations (global, admin, auth, etc.)
- **Export/Import** - Publish to JSON files or import from files

### No Artisan Commands Required

Everything can be done from the admin panel. Perfect for:
- Content managers
- Translators
- Non-technical team members

---

## 🌐 Supported Models

All OpenAI models supported:

| Model | Cost | Quality | Speed | Recommended For |
|-------|------|---------|-------|-----------------|
| gpt-4o-mini | $ | ⭐⭐⭐⭐ | ⚡⚡⚡⚡ | Most projects (default) |
| gpt-4o | $$ | ⭐⭐⭐⭐⭐ | ⚡⚡⚡⚡ | Best balance |
| gpt-4-turbo | $$$ | ⭐⭐⭐⭐⭐ | ⚡⚡⚡ | High quality |
| gpt-4 | $$$$ | ⭐⭐⭐⭐⭐ | ⚡⚡ | Premium only |
| gpt-3.5-turbo | $ | ⭐⭐⭐ | ⚡⚡⚡⚡⚡ | Budget projects |

Set in `.env`: `OPENAI_MODEL=gpt-4o-mini`

---

## 📦 Package vs Simple JSON Files

| Feature | This Package | JSON Files |
|---------|--------------|------------|
| Admin UI | ✅ Filament Panel | ❌ None |
| AI Translation | ✅ Built-in | ❌ Manual |
| Scanner | ✅ One-click button | ❌ Manual |
| Storage | ✅ Database | ❌ Files |
| Team Work | ✅ Easy | ❌ Git conflicts |
| Language Toggle | ✅ One-click | ❌ Config edit |

**Use this package when:**
- Managing 5+ languages
- Need AI translation  
- Want admin panel for non-developers
- Team collaboration required

**Use simple JSON files when:**
- 2-3 languages only
- Small projects (<100 keys)
- Solo developer

---

## 📚 Documentation

- **[Installation Guide](INSTALLATION.md)** - Complete setup instructions
- **[Configuration](INSTALLATION.md#-configuration)** - Customize settings
- **[Usage Examples](INSTALLATION.md#-basic-usage)** - How to use the package
- **[Troubleshooting](INSTALLATION.md#-troubleshooting)** - Common issues
- **[Changelog](CHANGELOG.md)** - Version history

---

## 🤝 Contributing

Contributions welcome! Please:
1. Fork the repository
2. Create a feature branch
3. Submit a pull request

---

## 📄 License

MIT License. See [LICENSE](LICENSE) file for details.

---

## ⭐ Credits

- **Author**: [Aba Abdellah](https://github.com/abaabdellah)
- **Powered by**: [Laravel](https://laravel.com) • [Filament](https://filamentphp.com) • [OpenAI](https://openai.com)
- **Inspired by**: [Spatie Translation Loader](https://github.com/spatie/laravel-translation-loader)

---

**⭐ If this package helps you, please star the repository!**

## ✨ Features

- ✅ **Database-backed translations** with JSON column storage for optimal performance
- ✅ **AI translation** via OpenAI (supports all models: GPT-4o, GPT-4 Turbo, GPT-4, GPT-3.5, etc.)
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
OPENAI_MODEL=gpt-4o-mini  # or gpt-4, gpt-4-turbo, gpt-4o, gpt-3.5-turbo, etc.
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
# Translate missing keys for Arabic
php artisan translate:ai ar

# Translate for all active languages
php artisan translate:ai --all

# Force re-translate (overwrite existing)
php artisan translate:ai ar --force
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
php artisan translate:ai ar

# AI translate for all active languages
php artisan translate:ai --all

# Force re-translate (overwrite existing translations)
php artisan translate:ai ar --force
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
        'model' => env('OPENAI_MODEL', 'gpt-4o-mini'),  // Any OpenAI model
        'max_tokens' => 150,
        'temperature' => 0.3,  // Lower = more consistent, Higher = more creative
    ],
    
    // Recommended models:
    // 'gpt-4o-mini'      - Fast, cheap, good quality (default)
    // 'gpt-4o'           - Best quality, faster than GPT-4
    // 'gpt-4-turbo'      - High quality, cost-effective
    // 'gpt-4'            - Premium quality (most expensive)
    // 'gpt-3.5-turbo'    - Fastest, cheapest (lower quality)
    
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

