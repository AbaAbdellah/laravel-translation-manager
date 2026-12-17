<?php

namespace AbaAbdellah\TranslationManager\Tests;

use AbaAbdellah\TranslationManager\Database\Seeders\PredefinedLanguagesSeeder;
use AbaAbdellah\TranslationManager\Models\Language;
use AbaAbdellah\TranslationManager\Models\Translation;
use AbaAbdellah\TranslationManager\Services\TranslationFileService;
use AbaAbdellah\TranslationManager\Services\TranslationScannerService;
use Illuminate\Support\Facades\DB;
use JsonException;
use LogicException;

final class InstallationTest extends TestCase
{
    public function test_fresh_install_publishes_all_migrations_and_seeds_languages(): void
    {
        self::assertSame(0, $this->artisan->call('translation-manager:install', ['--no-interaction' => true]));
        self::assertFileExists(config_path('translation-manager.php'));

        $this->migratePackage();
        self::assertSame(0, $this->artisan->call('db:seed', ['--class' => PredefinedLanguagesSeeder::class, '--force' => true]));
        self::assertSame('en', Language::where('is_default', true)->sole()->code);

        Language::where('code', 'fr')->update(['is_active' => false, 'name' => 'French']);
        $this->artisan->call('db:seed', ['--class' => PredefinedLanguagesSeeder::class, '--force' => true]);
        self::assertFalse(Language::where('code', 'fr')->sole()->is_active);
        self::assertSame('French', Language::where('code', 'fr')->sole()->name);

        file_put_contents(lang_path('en.json'), '{"home.welcome":"Welcome"}');
        self::assertSame(0, $this->artisan->call('translations:manage', ['action' => 'scan']));
        self::assertSame('Welcome', Translation::getTranslationFor('home.welcome', 'en'));
        self::assertSame(0, $this->artisan->call('translations:manage', ['action' => 'status']));
    }

    public function test_upgrade_preserves_legacy_values_and_backfills_scope_and_group(): void
    {
        $migrations = dirname(__DIR__).'/database/migrations/';
        (require $migrations.'create_languages_table.php')->up();
        (require $migrations.'create_translations_table.php')->up();
        DB::table('languages')->insert(['code' => 'en', 'name' => 'English', 'is_active' => true]);
        DB::table('translations')->insert([
            ['key' => 'validation.required', 'value' => '{"en":"Required"}'],
            ['key' => 'home.welcome', 'value' => '{"en":"Welcome"}'],
        ]);

        $migration = require $migrations.'align_translation_manager_schema.php';
        $migration->up();
        $migration->up();

        $validation = Translation::where('key', 'validation.required')->sole();
        self::assertSame('Required', $validation->getTranslation('en'));
        self::assertSame('validation', $validation->key_group);
        self::assertSame('system', $validation->scope);
        self::assertSame('user', Translation::where('key', 'home.welcome')->sole()->scope);
        self::assertTrue(Language::sole()->is_active);
    }

    public function test_clean_scan_keeps_existing_translations_without_a_default_language(): void
    {
        $this->migratePackage();
        Translation::updateTranslationFor('existing.key', 'en', 'Keep me');

        try {
            $this->app->make(TranslationScannerService::class)->scanAndSync(clean: true);
            self::fail('A clean scan requires an active default language.');
        } catch (LogicException) {
            self::assertSame('Keep me', Translation::getTranslationFor('existing.key', 'en'));
        }
    }

    public function test_export_preserves_unmanaged_keys_and_refuses_invalid_existing_json(): void
    {
        $this->migratePackage();
        Language::create(['code' => 'en', 'name' => 'English', 'is_active' => true, 'is_default' => true]);
        Translation::updateTranslationFor('existing.key', 'en', 'Updated');
        $original = '{"existing.key":"Original","unmanaged.key":"Keep me"}';
        file_put_contents(lang_path('en.json'), $original);

        $export = $this->app->make(TranslationFileService::class);
        self::assertSame(1, $export->publish());
        self::assertSame([
            'existing.key' => 'Updated',
            'unmanaged.key' => 'Keep me',
        ], json_decode(file_get_contents(lang_path('en.json')), true, flags: JSON_THROW_ON_ERROR));
        self::assertSame($original, file_get_contents(glob(storage_path('app/translation-backups/*.json'))[0]));

        file_put_contents(lang_path('en.json'), '{broken');
        try {
            $export->publish();
            self::fail('Invalid JSON must stop export.');
        } catch (JsonException) {
            self::assertSame('{broken', file_get_contents(lang_path('en.json')));
        }
    }
}
