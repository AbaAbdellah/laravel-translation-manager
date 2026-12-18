<?php

namespace AbaAbdellah\TranslationManager\Tests;

use AbaAbdellah\TranslationManager\Database\Seeders\PredefinedLanguagesSeeder;
use AbaAbdellah\TranslationManager\Filament\Resources\Languages\Pages\ListLanguages;
use AbaAbdellah\TranslationManager\Filament\Resources\Translations\Pages\ManageTranslations;
use AbaAbdellah\TranslationManager\Jobs\BatchTranslateMissingKeys;
use AbaAbdellah\TranslationManager\Models\Language;
use AbaAbdellah\TranslationManager\Models\Translation;
use AbaAbdellah\TranslationManager\Services\TranslationAiService;
use AbaAbdellah\TranslationManager\Services\TranslationFileService;
use AbaAbdellah\TranslationManager\Services\TranslationScannerService;
use Filament\Facades\Filament;
use Illuminate\Auth\GenericUser;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;
use OpenAI\Client;
use OpenAI\Contracts\ClientContract;
use OpenAI\Laravel\ServiceProvider;

final class AuditTranslationManagerTest extends TestCase
{
    protected function setUp(): void
    {
        $env = $_ENV['OPENAI_API_KEY'] ?? null;
        $server = $_SERVER['OPENAI_API_KEY'] ?? null;
        try {
            $_SERVER['OPENAI_API_KEY'] = $_ENV['OPENAI_API_KEY'] = 'audit-simulated';
            parent::setUp();
        } finally {
            if ($env === null) {
                unset($_ENV['OPENAI_API_KEY']);
            } else {
                $_ENV['OPENAI_API_KEY'] = $env;
            }
            if ($server === null) {
                unset($_SERVER['OPENAI_API_KEY']);
            } else {
                $_SERVER['OPENAI_API_KEY'] = $server;
            }
        }
        $this->migratePackage();
        Language::create(['code' => 'en', 'name' => 'English', 'is_default' => true, 'is_active' => true]);
        Language::create(['code' => 'fr', 'name' => 'French', 'is_active' => true]);
    }

    public function test_environment_key_is_enough_after_package_installation(): void
    {
        self::assertSame(0, $this->artisan->call('translation-manager:install', ['--no-interaction' => true]));
        self::assertTrue(config('translation-manager.openai.api_key') === 'audit-simulated');
        $ai = new class extends TranslationAiService
        {
            public function ready(): bool
            {
                return $this->hasApiKey();
            }
        };
        self::assertTrue($ai->ready(), 'The service must use the configured package key.');
    }

    public function test_published_openai_provider_configuration_enables_client(): void
    {
        self::assertSame(0, $this->artisan->call('vendor:publish', ['--provider' => ServiceProvider::class]));
        self::assertFileExists(config_path('openai.php'));
        // Simulate the next application boot.
        $cfg = require config_path('openai.php');
        $cfg['api_key'] = 'audit-simulated';
        config(['openai' => $cfg]);
        self::assertInstanceOf(Client::class, app(ClientContract::class));
    }

    private function scanner(): TranslationScannerService
    {
        return app(TranslationScannerService::class);
    }

    private function panel(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('translation-test'));
        Livewire::actingAs(new GenericUser(['id' => 1]));
        Gate::define('translation-manager.view', fn () => true);
        Gate::define('translation-manager.edit', fn () => true);
        Gate::define('translation-manager.translate', fn () => false);
    }

    public function test_hydrate_preserves_a_sentence_equal_to_its_key(): void
    {
        $key = 'Your payment was received.';
        file_put_contents(lang_path('en.json'), json_encode([$key => $key]));
        $this->artisan->call('translations:manage', ['action' => 'hydrate']);
        app(TranslationFileService::class)->publish();
        self::assertSame($key, Translation::getTranslationFor($key, 'en'));
    }

    public function test_clean_rejects_malformed_input_before_committing(): void
    {
        Translation::updateTranslationFor('home.title', 'en', 'Original');
        file_put_contents(lang_path('en.json'), '{"home.title":');
        try {
            $this->scanner()->scanAndSync(clean: true);
        } catch (\JsonException $exception) {
            self::assertSame('Original', Translation::getTranslationFor('home.title', 'en'));

            return;
        }
        self::fail('Invalid JSON accepted. Remaining rows = '.Translation::count());
    }

    public function test_scanner_preserves_manual_translation_during_ai_request(): void
    {
        Translation::updateTranslationFor('home.title', 'en', 'Title');
        $ai = $this->createMock(TranslationAiService::class);
        $ai->method('translateBatch')->willReturnCallback(function () {
            Translation::updateTranslationFor('home.title', 'fr', 'Saisie humaine');

            return ['home.title' => 'Résultat IA'];
        });
        $this->app->instance(TranslationAiService::class, $ai);
        $this->scanner()->scanAndSync(autoTranslate: true);
        self::assertSame('Saisie humaine', Translation::getTranslationFor('home.title', 'fr'));
    }

    public function test_activation_respects_refusal_of_translation_in_panel(): void
    {
        $this->panel();
        Queue::fake();
        config(['translation-manager.queue.auto_translate_on_activation' => true]);
        Translation::updateTranslationFor('home.title', 'en', 'Title');
        $de = Language::create(['code' => 'de', 'name' => 'German', 'is_active' => false]);
        self::assertFalse(Gate::allows('translation-manager.translate'));
        Livewire::test(ListLanguages::class)->call('updateTableColumnState', 'is_active', (string) $de->id, true);
        self::assertTrue($de->fresh()->is_active);
        Queue::assertNotPushed(BatchTranslateMissingKeys::class);
    }

    public function test_scanner_uses_configured_paths(): void
    {
        mkdir(base_path('custom'));
        config(['translation-manager.scanner.paths' => ['custom']]);
        file_put_contents(base_path('custom/a.php'), "<?php __('custom.title');");
        file_put_contents(base_path('app/b.php'), "<?php __('other.title');");
        $this->scanner()->scanAndSync();
        self::assertEqualsCanonicalizing(['custom.title'], Translation::pluck('key')->all());
    }

    public function test_scanner_finds_french_literals_in_default_path(): void
    {
        file_put_contents(base_path('app/a.php'), "<?php __('Été'); __(\"L'accueil\"); __('Hello world');");
        $this->scanner()->scanAndSync();
        self::assertEqualsCanonicalizing(['Été', "L'accueil", 'Hello world'], Translation::pluck('key')->all());
    }

    public function test_status_icon_is_visible_in_filament(): void
    {
        $this->panel();
        $record = Translation::create(['key' => 'home.test', 'text' => ['en' => 'Test']]);
        $page = Livewire::test(ManageTranslations::class)->assertOk()->assertCanSeeTableRecords([$record]);
        $column = $page->instance()->getTable()->getColumn('status')->record($record);
        self::assertStringContainsString('<svg', $column->toEmbeddedHtml());
    }

    public function test_invalid_second_file_leaves_first_file_unchanged(): void
    {
        Translation::create(['key' => 'home.test', 'text' => ['en' => 'Updated', 'fr' => 'Modifié']]);
        $original = '{"home.test":"Original"}';
        file_put_contents(lang_path('en.json'), $original);
        file_put_contents(lang_path('fr.json'), '{broken');
        try {
            app(TranslationFileService::class)->publish();
            self::fail('Expected an export exception');
        } catch (\JsonException $e) {
            self::assertSame($original, file_get_contents(lang_path('en.json')));
        }
    }

    public function test_two_editors_saving_different_locales_keep_both_edits(): void
    {
        $first = Translation::create(['key' => 'home.test', 'text' => ['en' => 'Original']]);
        $second = $first->fresh();
        $first->setTranslation('en', 'Updated')->save();
        $second->setTranslation('fr', 'Modifié')->save();
        self::assertSame(['en' => 'Updated', 'fr' => 'Modifié'], $second->fresh()->text);
    }

    public function test_job_failure_is_visible_to_the_queue_when_no_key_is_configured(): void
    {
        config(['openai.api_key' => null, 'translation-manager.openai.api_key' => null]);
        Translation::updateTranslationFor('home.title', 'en', 'Title');
        $job = (new BatchTranslateMissingKeys('fr', 'French', 15, 0))->withFakeQueueInteractions();
        $job->handle(app(TranslationAiService::class));
        self::assertSame('failed', Cache::get('batch_translate_progress:fr')['status']);
        $job->assertFailed();
    }

    public function test_source_is_present_if_only_target_language_has_a_file(): void
    {
        file_put_contents(lang_path('fr.json'), '{"Welcome":"Bienvenue"}');
        file_put_contents(base_path('app/a.php'), "<?php __('Welcome');");
        $this->scanner()->scanAndSync();
        self::assertSame('Welcome', Translation::getTranslationFor('Welcome', 'en'));
    }

    public function test_php_and_json_collision_matches_laravel(): void
    {
        mkdir(lang_path('en'));
        file_put_contents(lang_path('en/page.php'), "<?php return ['title'=>'PHP'];");
        file_put_contents(lang_path('en.json'), '{"page.title":"JSON"}');
        $runtime = __('page.title', [], 'en');
        self::assertSame('JSON', $runtime);
        $this->scanner()->scanAndSync();
        app(TranslationFileService::class)->publish();
        self::assertSame($runtime, json_decode(file_get_contents(lang_path('en.json')), true)['page.title']);
    }

    public function test_zero_means_translated_everywhere(): void
    {
        $t = Translation::create(['key' => 'count.zero', 'text' => ['en' => 'Zero', 'fr' => '0']]);
        self::assertSame(0, Translation::missingFor('fr')->count());
        self::assertTrue($t->isFullyTranslated());
    }

    public function test_seeder_uses_published_list(): void
    {
        config(['translation-manager.predefined_languages' => [
            ['code' => 'fr_CA', 'name' => 'Français canadien', 'flag' => 'ca', 'is_active' => true],
        ]]);
        (new PredefinedLanguagesSeeder)->run();
        self::assertSame(['en', 'fr', 'fr_CA'], Language::orderBy('id')->pluck('code')->all());
    }

    public function test_ai_keeps_numeric_key_identity(): void
    {
        config(['openai.api_key' => 'simulated']);
        $ai = new class extends TranslationAiService
        {
            protected function callWithRetry(callable $fn, string $label, int $maxRetries = 2): mixed
            {
                return '{"404":"Introuvable"}';
            }
        };
        self::assertSame([404 => 'Introuvable'], $ai->translateBatch([404 => 'Not found'], 'French'));
    }

    public function test_missing_credentials_are_reported_before_queueing(): void
    {
        config(['openai.api_key' => null, 'translation-manager.openai.api_key' => null]);
        Queue::fake();
        Translation::updateTranslationFor('home.title', 'en', 'Title');
        $exit = $this->artisan->call('translations:manage', ['action' => 'translate', '--lang' => 'fr']);
        self::assertNotSame(0, $exit);
        Queue::assertNothingPushed();
    }

    public function test_database_queue_round_trip_with_simulated_ai(): void
    {
        Schema::create('jobs', function ($t) {
            $t->id();
            $t->string('queue')->index();
            $t->longText('payload');
            $t->unsignedTinyInteger('attempts');
            $t->unsignedInteger('reserved_at')->nullable();
            $t->unsignedInteger('available_at');
            $t->unsignedInteger('created_at');
        });
        config(['translation-manager.queue.connection' => 'database', 'translation-manager.queue.queue' => 'translations']);
        $ai = $this->createMock(TranslationAiService::class);
        $ai->method('translateBatch')->willReturn(['home.title' => 'Titre']);
        $this->app->instance(TranslationAiService::class, $ai);
        Translation::updateTranslationFor('home.title', 'en', 'Title');
        dispatch(new BatchTranslateMissingKeys('fr', 'French', 15, 0));
        $job = Queue::connection('database')->pop('translations');
        self::assertNotNull($job);
        $job->fire();
        self::assertSame('Titre', Translation::getTranslationFor('home.title', 'fr'));
        self::assertSame('done', Cache::get('batch_translate_progress:fr')['status']);
        self::assertSame(0, DB::table('jobs')->count());
    }

    public function test_measure_queries(): void
    {
        $this->panel();
        $entries = [];
        for ($i = 0; $i < 100; $i++) {
            $entries["home.key$i"] = "Text $i";
        }
        file_put_contents(lang_path('en.json'), json_encode($entries));
        DB::enableQueryLog();
        $this->scanner()->scanAndSync();
        $scan = count(DB::getQueryLog());
        DB::flushQueryLog();
        Livewire::test(ManageTranslations::class)->assertOk();
        $queries = collect(DB::getQueryLog());
        $languages = $queries->filter(fn ($q) => str_contains($q['query'], 'select "code" from "languages"'))->count();
        self::assertLessThan(50, $scan);
        self::assertLessThan(3, $languages);
        if (getenv('REPORT_QUERIES')) {
            fwrite(STDOUT, "\nScan (100) = $scan SQL. Page = ".$queries->count()." SQL, including $languages locale code queries.\n");
        }
        self::assertSame(100, Translation::count());
    }

    public function test_changed_source_is_not_translated_from_stale_snapshot(): void
    {
        $row = Translation::create(['key' => 'a', 'text' => ['en' => 'First']]);
        Translation::updateTranslationFor('a', 'en', 'Second');
        self::assertFalse($row->saveMissingTranslation('fr', 'Premier', 'en'));
        self::assertSame('', $row->fresh()->getTranslation('fr'));
    }

    public function test_worker_refuses_a_mismatched_tenant(): void
    {
        $job = (new BatchTranslateMissingKeys('fr', 'French'))->withFakeQueueInteractions();
        $job->tenantKey = 'different';
        $ai = $this->createMock(TranslationAiService::class);
        $ai->expects(self::never())->method('translateBatch');
        $job->handle($ai);
        $job->assertFailed();
    }

    public function test_selected_rows_job_does_not_touch_other_keys(): void
    {
        $row = Translation::create(['key' => 'one', 'text' => ['en' => 'One']]);
        Translation::create(['key' => 'two', 'text' => ['en' => 'Two']]);
        $ai = $this->createMock(TranslationAiService::class);
        $ai->expects(self::once())->method('translateBatch')->with(['one' => 'One'])->willReturn(['one' => 'Un']);
        (new BatchTranslateMissingKeys('fr', 'French', delaySeconds: 0, recordIds: [$row->id]))->handle($ai);
        self::assertSame('Un', $row->fresh()->getTranslation('fr'));
        self::assertSame('', Translation::getTranslationFor('two', 'fr'));
    }

    public function test_language_code_is_validated(): void
    {
        self::assertSame('zh-Hant-TW', Language::validateCode('zh-Hant-TW'));
        $this->expectException(\InvalidArgumentException::class);
        Language::create(['code' => 'bad/code', 'name' => 'Invalid']);
    }

    public function test_empty_clean_keeps_catalog(): void
    {
        Translation::updateTranslationFor('existing', 'en', 'Keep');
        try {
            $this->scanner()->scanAndSync(clean: true);
            self::fail('Empty clean must fail.');
        } catch (\LogicException) {
            self::assertSame('Keep', Translation::getTranslationFor('existing', 'en'));
        }
    }

    public function test_monthly_reservation_counts_single_requests_and_enforces_cap(): void
    {
        $service = new class extends TranslationAiService
        {
            protected function tenantId(): ?string
            {
                return 'test';
            }

            protected function tenantMonthlyLimit(): ?int
            {
                return 1;
            }

            public function request(): mixed
            {
                return $this->callWithRetry(fn () => 'ok', 'test');
            }
        };
        self::assertSame('ok', $service->request());
        self::assertNull($service->request());
        self::assertSame(1, $service->tenantMonthlyUsed());
    }

    public function test_ai_preserves_markup_placeholders_and_plural_selectors(): void
    {
        $ai = new class extends TranslationAiService
        {
            protected function callWithRetry(callable $fn, string $label, int $maxRetries = 2): mixed
            {
                return '{"bad":"Un","range":"{2} Un|[2,*] Plusieurs","html":"<b>Texte</b>","ok":"{1} Un|[2,*] :count articles"}';
            }
        };
        self::assertSame(['ok' => '{1} Un|[2,*] :count articles'], $ai->translateBatch([
            'bad' => 'One|Many',
            'range' => '{1} One|[2,*] Many',
            'html' => 'Text',
            'ok' => '{1} One|[2,*] :count items',
        ], 'French'));
        self::assertNull($ai->translate('Hello :name', 'French'));
    }

    public function test_scan_finds_plural_custom_patterns_and_unicode_without_php_comments(): void
    {
        config(['translation-manager.scanner.patterns' => ['/localize\("([^"]+)"\)/']]);
        file_put_contents(base_path('app/keys.php'), <<<'PHP'
<?php
// __('old.key');
trans_choice('items.count', 2);
localize("custom.key");
__('مرحبا');
__('日本語');
PHP);
        $this->scanner()->scanAndSync();
        self::assertEqualsCanonicalizing(['items.count', 'custom.key', 'مرحبا', '日本語'], Translation::pluck('key')->all());
    }

    public function test_hydrate_force_and_numeric_round_trip(): void
    {
        Translation::updateTranslationFor('old.key', 'en', 'Manual');
        file_put_contents(lang_path('en.json'), '{"old.key":"File","404":"Not found","0":"Zero","001":"First"}');
        $this->scanner()->hydrate();
        self::assertSame('Manual', Translation::getTranslationFor('old.key', 'en'));
        $this->scanner()->hydrate(force: true);
        self::assertSame('File', Translation::getTranslationFor('old.key', 'en'));
        app(TranslationFileService::class)->publish();
        self::assertSame('Not found', Translation::getTranslationFor('404', 'en'));
        self::assertSame('Zero', Translation::getTranslationFor('0', 'en'));
        self::assertSame('First', Translation::getTranslationFor('001','en'));
    }
}
