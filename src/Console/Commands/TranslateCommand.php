<?php

namespace AbaAbdellah\TranslationManager\Console\Commands;

use AbaAbdellah\TranslationManager\Jobs\BatchTranslateMissingKeys;
use AbaAbdellah\TranslationManager\Models\Language;
use AbaAbdellah\TranslationManager\Models\Translation;
use AbaAbdellah\TranslationManager\Services\TranslationFileService;
use AbaAbdellah\TranslationManager\Services\TranslationScannerService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

class TranslateCommand extends Command
{
    protected $signature = 'translations:manage
                            {action=status : Action to run: status, scan, hydrate, translate, publish, clear-cache}
                            {--lang= : Target language code (e.g., fr, ar)}
                            {--force : Replace existing values when hydrating from files}';

    protected $description = 'Manage translations: scan, hydrate from JSON, translate via AI, publish, and check status';

    public function handle(): int
    {
        $action = $this->argument('action');

        return match ($action) {
            'status' => $this->showStatus(),
            'scan' => $this->scanKeys(),
            'hydrate' => $this->hydrateFromJson(),
            'translate' => $this->translateMissing(),
            'publish' => $this->publishJsonFiles(),
            'clear-cache' => $this->clearCache(),
            default => $this->error("Unknown action: {$action}") ?? 1,
        };
    }

    /**
     * Show translation coverage status.
     */
    protected function showStatus(): int
    {
        $rows = [];
        foreach (Translation::getCachedStats() as $stats) {
            $rows[] = [
                $stats['name'], $stats['code'], $stats['total'], $stats['translated'],
                $stats['total'] - $stats['translated'], $stats['pct'].'%',
            ];
        }

        $this->table(
            ['Language', 'Code', 'Total Keys', 'Translated', 'Missing', 'Coverage'],
            $rows
        );

        return 0;
    }

    /**
     * Scan codebase for translation keys.
     */
    protected function scanKeys(): int
    {
        $this->info('Scanning codebase for translation keys...');
        app(TranslationScannerService::class)->scanAndSync();
        $this->info('Scan complete!');

        return $this->showStatus();
    }

    /**
     * Hydrate translations from lang/*.json AND lang/{locale}/*.php files.
     */
    protected function hydrateFromJson(): int
    {
        $this->info('Hydrating translations from lang files (JSON + PHP)...');

        app(TranslationScannerService::class)->hydrate((bool) $this->option('force'));
        $this->info('Hydration complete.');

        return 0;
    }

    /**
     * Dispatch batch translation jobs for missing keys.
     */
    protected function translateMissing(): int
    {
        if ($this->option('force')) {
            $this->error('--force is only supported by hydrate.');

            return self::INVALID;
        }

        if (! Language::where('is_default', true)->where('is_active', true)->exists()) {
            $this->error('Set an active default language before translating.');

            return self::FAILURE;
        }

        $targets = Language::where('is_default', false)->where('is_active', true);
        $langFilter = $this->option('lang');
        if ($langFilter !== null) {
            $targets->where('code', $langFilter);
        }

        $languages = $targets->get();
        if ($langFilter !== null && $languages->isEmpty()) {
            $this->error("No active target language matches {$langFilter}.");

            return self::INVALID;
        }

        if (! config('openai.api_key')) {
            $this->error('Configure OPENAI_API_KEY before translating.');

            return self::FAILURE;
        }

        foreach ($languages as $lang) {
            $missing = Translation::missingFor($lang->code)->count();

            if ($missing === 0) {
                $this->info("{$lang->name}: fully translated!");

                continue;
            }

            $this->info("Dispatching batch job for {$lang->name} ({$missing} missing)...");
            dispatch(new BatchTranslateMissingKeys(
                localeCode: $lang->code,
                languageName: $lang->name,
            ));
        }

        $this->info('Run a worker for the configured translation queue.');

        return 0;
    }

    /**
     * Publish DB translations to lang/*.json files.
     */
    protected function publishJsonFiles(): int
    {
        $this->info('Publishing translations to lang/*.json files...');
        app(TranslationFileService::class)->publish();
        $this->info('Published!');

        return 0;
    }

    /**
     * Clear all translation caches.
     */
    protected function clearCache(): int
    {
        foreach (Language::where('is_active', true)->get() as $lang) {
            Cache::forget('translations_'.$lang->code);
        }
        Cache::forget(Translation::statsCacheKey());

        $this->info('Translation caches cleared!');

        return 0;
    }
}
