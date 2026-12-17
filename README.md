# Laravel Translation Manager

Manage application translations in a Filament panel, import existing language files, scan source code for literal translation keys, and export translations to Laravel JSON files. OpenAI can fill missing translations when you configure it.

## Requirements

- PHP 8.2+ and Filament 4.
- Laravel 12.70 or later in the 12.x series and OpenAI PHP for Laravel 0.22. Use a current patch release.
- A Laravel queue worker is required for asynchronous AI translation. Set an OpenAI API key only if you use AI features.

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

## Development

```sh
composer install
composer test
```

The test suite boots a temporary Laravel application with SQLite in memory. GitHub Actions runs the regression suite on PHP 8.2 through 8.5 and installs the checkout into an official Laravel 12 application skeleton. See the [release checklist](GITHUB_PUBLISH.md).

## License

[MIT](LICENSE)
