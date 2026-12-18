# Laravel Translation Manager

Manage application translations in a Filament panel, import existing language files, scan source code for literal translation keys, and export translations to Laravel JSON files. OpenAI can fill missing translations when you configure it.

## Requirements

- Laravel 12.70+ (12.x) or Laravel 13.x, with Filament 4 or Filament 5.
- PHP 8.2+ for Laravel 12 and PHP 8.3+ for Laravel 13.
- OpenAI PHP for Laravel 0.22. Use current patch releases of your dependencies.
- A Laravel queue worker is required for asynchronous AI translation. Set an OpenAI API key only if you use AI features.

| Laravel | Filament | Livewire |
| --- | --- | --- |
| 12 or 13 | 4.x | 3.x |
| 12 or 13 | 5.x | 4.x |

## Install

From a Laravel application, once the package is available in your Composer repository:

```sh
composer require abaabdellah/laravel-translation-manager
php artisan translation-manager:install --no-interaction
php artisan migrate
php artisan db:seed --class='AbaAbdellah\TranslationManager\Database\Seeders\PredefinedLanguagesSeeder'
```

Register the plugin in your chosen Filament panel, then grant access through Laravel gates. Start with the [installation guide](INSTALLATION.md) for the panel, permissions, and worker setup.

## Manage translations

```sh
php artisan translations:manage scan
php artisan translations:manage status
php artisan translations:manage hydrate
php artisan translations:manage translate --lang=fr
php artisan translations:manage publish
```

| Action | What it does |
| --- | --- |
| `scan` | Imports missing values from language files and discovers supported literal keys in PHP, Blade, JavaScript, TypeScript, and Vue files. |
| `status` | Reports coverage for active languages. |
| `hydrate` | Imports JSON and PHP language files for active languages. Add `--force` to replace existing values. |
| `translate` | Queues translations for active languages other than the default. Omit `--lang` to queue all eligible languages. |
| `publish` | Merges translated entries into matching `lang/{locale}.json` files, with a backup of each existing file. |
| `clear-cache` | Clears cached translation statistics and active-locale translation entries. |

`scan` and `hydrate` recognize flat JSON and top-level PHP language groups. Export writes JSON only. The package does not register a database translation loader. Laravel continues to resolve translations through its configured language files and loader.

See the [2.1.1 upgrade notes](INSTALLATION.md#upgrading-to-211) for scanner configuration, AI quotas, worker isolation and safe publication. Back up the database before using the clean scan.

## Development

```sh
composer install
composer test
```

The test suite boots a temporary Laravel application with SQLite in memory. GitHub Actions tests all four Laravel and Filament combinations across PHP 8.2 through 8.5 where supported, and installs the checkout into fresh Laravel 12 and 13 applications with both Filament versions. See the [release checklist](GITHUB_PUBLISH.md).

## License

[MIT](LICENSE)
