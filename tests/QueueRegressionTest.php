<?php

namespace AbaAbdellah\TranslationManager\Tests;

use AbaAbdellah\TranslationManager\Jobs\BatchTranslateMissingKeys;
use AbaAbdellah\TranslationManager\Models\Language;
use AbaAbdellah\TranslationManager\Models\Translation;
use AbaAbdellah\TranslationManager\Services\TranslationAiService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;

final class QueueRegressionTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->migratePackage();
        config(['openai.api_key' => 'simulated']);
        Language::create(['code' => 'en', 'name' => 'English', 'is_active' => true, 'is_default' => true]);
        Language::create(['code' => 'fr', 'name' => 'French', 'is_active' => true]);

        foreach (['first', 'second', 'third', 'fourth'] as $key) {
            Translation::updateTranslationFor($key, 'en', $key);
        }
    }

    public function test_translate_dispatches_to_configured_queue_without_touching_host_jobs(): void
    {
        Schema::create('jobs', fn (Blueprint $table) => $table->string('payload'));
        DB::table('jobs')->insert(['payload' => 'unrelated work']);
        config([
            'translation-manager.queue.connection' => 'database',
            'translation-manager.queue.queue' => 'translations',
            'translation-manager.queue.batch_size' => 2,
        ]);
        Cache::put('openai_rate_limit_until', time() + 600);
        Queue::fake();

        self::assertSame(0, $this->artisan->call('translations:manage', ['action' => 'translate', '--lang' => 'fr']));
        self::assertSame(['unrelated work'], DB::table('jobs')->pluck('payload')->all());
        self::assertTrue(Cache::has('openai_rate_limit_until'));
        Queue::assertPushedOn('translations', BatchTranslateMissingKeys::class, fn ($job) => $job->connection === 'database'
            && $job->chunkSize === 2
            && $job->localeCode === 'fr');
    }

    public function test_processing_multiple_chunks_does_not_skip_missing_rows(): void
    {
        $ai = $this->createMock(TranslationAiService::class);
        $ai->expects(self::exactly(2))->method('translateBatch')
            ->willReturnCallback(fn ($items) => array_map(strtoupper(...), $items));

        (new BatchTranslateMissingKeys('fr', 'French', 2, 0))->handle($ai);

        self::assertSame(0, Translation::missingFor('fr')->count());
        self::assertSame('done', Cache::get('batch_translate_progress:fr')['status']);
        self::assertSame(4, Cache::get('batch_translate_progress:fr')['translated']);
    }

    public function test_partial_response_does_not_write_unrequested_keys_or_overwrite_manual_translation(): void
    {
        $ai = $this->createMock(TranslationAiService::class);
        $ai->method('translateBatch')->willReturnCallback(function () {
            Translation::updateTranslationFor('first', 'fr', 'Manual');

            return ['first' => 'AI', 'second' => 'Deuxième', 'unrequested' => 'Ignore'];
        });

        (new BatchTranslateMissingKeys('fr', 'French', 4, 0))->handle($ai);

        self::assertSame('Manual', Translation::getTranslationFor('first', 'fr'));
        self::assertSame('Deuxième', Translation::getTranslationFor('second', 'fr'));
        self::assertNull(Translation::getTranslationFor('unrequested', 'fr'));
        self::assertSame('partial', Cache::get('batch_translate_progress:fr')['status']);
        self::assertSame(2, Cache::get('batch_translate_progress:fr')['remaining']);
    }

    public function test_rate_limit_releases_and_retry_recovers_all_unfinished_rows(): void
    {
        $interrupted = false;
        $ai = $this->createMock(TranslationAiService::class);
        $ai->method('isRateLimited')->willReturnCallback(function () use (&$interrupted) {
            return $interrupted;
        });
        $ai->method('cooldownRemaining')->willReturn(45);
        $ai->expects(self::once())->method('translateBatch')->willReturnCallback(function () use (&$interrupted) {
            $interrupted = true;

            return ['second' => 'Deuxième'];
        });
        $job = (new BatchTranslateMissingKeys('fr', 'French', 2, 0))->withFakeQueueInteractions();
        $job->handle($ai);
        $job->assertReleased(45);
        self::assertSame(3, Cache::get('batch_translate_progress:fr')['remaining']);

        $retry = $this->createMock(TranslationAiService::class);
        $retry->method('translateBatch')->willReturnCallback(fn ($items) => array_map(strtoupper(...), $items));
        $job->handle($retry);

        self::assertSame(0, Translation::missingFor('fr')->count());
        self::assertSame('Deuxième', Translation::getTranslationFor('second', 'fr'));
        self::assertSame('done', Cache::get('batch_translate_progress:fr')['status']);
    }

    public function test_empty_ai_response_does_not_report_success(): void
    {
        $ai = $this->createMock(TranslationAiService::class);
        $ai->method('translateBatch')->willReturn([]);

        (new BatchTranslateMissingKeys('fr', 'French', 4, 0))->handle($ai);

        self::assertSame('failed', Cache::get('batch_translate_progress:fr')['status']);
        self::assertSame(4, Cache::get('batch_translate_progress:fr')['remaining']);
    }
}
