# Installation and operation

## Fresh installation

Follow the [installation commands](README.md#install). The seed command adds missing predefined languages and keeps existing language settings. If there is no default language, it selects an active language, preferring `app.locale`.

Choose Filament 4 or 5 to match your application. Filament 5 uses Livewire 4, while Filament 4 uses Livewire 3. Laravel 13 requires PHP 8.3 or later. The [compatibility matrix](README.md#requirements) lists the supported combinations.

## Filament panel

Create a panel first if the application does not have one.

```sh
php artisan filament:install --panels
```

Add the plugin inside the panel provider's `panel()` method.

```php
use AbaAbdellah\TranslationManager\Filament\TranslationManagerPlugin;

// Add to the existing panel configuration.
$panel->plugin(new TranslationManagerPlugin);
```

In an application service provider, define the following Laravel gates using your application's authorization rules. The package requires an explicit permission for panel access.

| Ability | Grants |
| --- | --- |
| `translation-manager.view` | Open the Languages and Translations pages. |
| `translation-manager.edit` | Edit translations, manage language toggles, and scan source code. |
| `translation-manager.translate` | Request OpenAI translations and reset the OpenAI cooldown. AI during scan and AI for selected rows also require `edit`. |
| `translation-manager.publish` | Write translations to the application's language directory. |
| `translation-manager.delete` | Delete selected translations or use the clean option during a scan. A clean scan also requires `edit` and an active default language. |

For example, define `translation-manager.view` for a role that already has access to the panel.

```php
use App\Models\User;
use Illuminate\Support\Facades\Gate;

Gate::define('translation-manager.view', fn (User $user): bool => $user->can('view-localization'));
```

Here `view-localization` is an application-defined ability. Define the other package abilities according to the privileges your application grants. A clean scan rebuilds the translation catalog from source and files in a database transaction. Export or back up any database-only translations first.

## OpenAI and workers

Set `OPENAI_API_KEY` for the OpenAI PHP integration. Select a Chat Completions model that supports the parameters used by the package, including JSON object responses for batches. Source text, keys for batch requests, and translation context can be sent to OpenAI. Enabling AI can incur usage charges.

Set `OPENAI_MODEL` before configuration is cached. For asynchronous translation, set the desired queue connection and name. The example assumes the database queue tables have been migrated.

```dotenv
OPENAI_MODEL=gpt-4o-mini
TRANSLATION_QUEUE_CONNECTION=database
TRANSLATION_QUEUE_NAME=translations
TRANSLATION_BATCH_SIZE=15
```

```sh
php artisan queue:work database --queue=translations
```

If the queue settings are omitted, jobs use the application's connection and default queue. Set the connection's `retry_after` or visibility timeout above the job's 300-second timeout. Rate-limited jobs are released and retry the rows still missing from the database. A job can finish with untranslated rows if the API returns incomplete output. Use `status` to inspect coverage and request another pass after resolving the cause. Set `TRANSLATION_AUTO_ON_ACTIVATION=true` only if you want activating a language to dispatch AI work automatically.

## Export and upgrade

Grant the PHP process write access to the language directory and to `storage/app/translation-backups`. Export merges database translations into existing JSON files. Keys only present in the file are preserved. Review the output and include the updated JSON files in deployment if your servers use immutable releases. PHP group files are left as provided by the application.

For upgrades from 1.0 or 1.1, upgrade the host to a supported Laravel 12 or 13 patch release first. Back up the database and deploy while translation workers are stopped. After updating the package, publish migrations and run them.

Existing 2.0 installations can update to 2.1 while keeping their Laravel 12 and Filament 4 setup. If upgrading the host framework or panel, follow the [Laravel 13 upgrade guide](https://laravel.com/docs/13.x/upgrade) and the [Filament 5 upgrade guide](https://filamentphp.com/docs/5.x/upgrade-guide) as applicable. The package uses the same schema, panel plugin and permission gates for both supported major versions.

```sh
php artisan vendor:publish --tag=translation-manager-migrations
php artisan migrate
php artisan db:seed --class='AbaAbdellah\TranslationManager\Database\Seeders\PredefinedLanguagesSeeder'
```

The alignment migration preserves existing language and translation rows. It upgrades the original `value` column to `text` where needed, adds missing fields, and normalizes the old `global` scope. For upgrades with a previously published config, compare the new defaults and configure the target queue before resuming workers. Add the Filament gates before users return to the panel. Verify coverage and restart the application's workers.

The code can use tenancy context supplied by an application. Separate tenant database connections, queue context, cache and output paths require host-side configuration and integration testing before use.
