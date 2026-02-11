<?php

namespace AbaAbdellah\TranslationManager\Console\Commands;

use AbaAbdellah\TranslationManager\Jobs\BatchTranslateMissingKeys;
use AbaAbdellah\TranslationManager\Models\Language;
use AbaAbdellah\TranslationManager\Models\Translation;
use AbaAbdellah\TranslationManager\Services\TranslationFileService;
use AbaAbdellah\TranslationManager\Services\TranslationScannerService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class TranslateCommand extends Command
{
    protected $signature = 'translations:manage
                            {action=status : Action to run: status, scan, hydrate, translate, publish, clear-cache}
                            {--lang= : Target language code (e.g., fr, ar)}
                            {--force : Force re-translation of existing values}';

    protected $description = 'Manage translations: scan, hydrate from JSON, translate via AI, publish, and check status';

    public function handle(): int
    {
        $action = $this->argument('action');

        return match ($action) {
            'status'      => $this->showStatus(),
            'scan'        => $this->scanKeys(),
            'hydrate'     => $this->hydrateFromJson(),
            'translate'   => $this->translateMissing(),
            'publish'     => $this->publishJsonFiles(),
            'clear-cache' => $this->clearCache(),
            default       => $this->error("Unknown action: {$action}") ?? 1,
        };
    }

    /**
     * Show translation coverage status.
     */
    protected function showStatus(): int
    {
        $languages = Language::where('is_active', true)->get();
        $translations = Translation::all();
        $totalKeys = $translations->count();

        $rows = [];
        foreach ($languages as $lang) {
            $translated = 0;
            $empty = 0;

            foreach ($translations as $t) {
                $value = $t->getTranslation($lang->code);
                if (!empty($value)) {
                    $translated++;
                } else {
                    $empty++;
                }
            }

            $pct = $totalKeys > 0 ? round($translated / $totalKeys * 100) : 0;

            $rows[] = [
                $lang->name,
                $lang->code,
                $totalKeys,
                $translated,
                $empty,
                "{$pct}%",
            ];
        }

        $this->table(
            ['Language', 'Code', 'Total Keys', 'Translated', 'Missing', 'Coverage'],
            $rows
        );

        $jobs = DB::table('jobs')->count();
        $failed = DB::table('failed_jobs')->count();
        $this->info("Queue: {$jobs} pending, {$failed} failed");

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

        $languages = Language::where('is_active', true)->get();
        $defaultLang = $languages->where('is_default', true)->first();

        foreach ($languages as $lang) {
            $flat = [];

            // 1. Load JSON file
            $jsonPath = lang_path("{$lang->code}.json");
            if (file_exists($jsonPath)) {
                $decoded = json_decode(file_get_contents($jsonPath), true);
                if (is_array($decoded)) {
                    $flat = $this->flattenArray($decoded);
                    $this->info("  {$lang->code}.json: " . count($flat) . " entries");
                }
            }

            // 2. Load PHP files (e.g. lang/en/admin.php, lang/en/frontend.php)
            $phpDir = lang_path($lang->code);
            if (is_dir($phpDir)) {
                $phpFiles = glob($phpDir . '/*.php');
                foreach ($phpFiles as $phpFile) {
                    $group = pathinfo($phpFile, PATHINFO_FILENAME);
                    $data = include $phpFile;
                    if (is_array($data)) {
                        $phpFlat = $this->flattenArray($data, $group);
                        $flat = array_merge($flat, $phpFlat);
                        $this->info("  {$lang->code}/{$group}.php: " . count($phpFlat) . " entries");
                    }
                }
            }

            if (empty($flat)) {
                $this->warn("  {$lang->code}: no lang files found — skipping");
                continue;
            }

            $this->info("  {$lang->code}: " . count($flat) . " total entries");

            $created = $updated = 0;
            foreach ($flat as $key => $value) {
                $existing = Translation::where('key', $key)->first();

                if (!$existing) {
                    $group = explode('.', $key)[0] ?? 'general';
                    Translation::withoutEvents(fn () => Translation::create([
                        'key' => $key,
                        'key_group' => $group,
                        'scope' => Translation::detectScope($key),
                        'text' => [$lang->code => $value],
                    ]));
                    $created++;
                } else {
                    $currentValue = $existing->getTranslation($lang->code);
                    $isEmpty = empty($currentValue) || $currentValue === $existing->key;

                    if ($isEmpty || $this->option('force')) {
                        Translation::withoutEvents(function () use ($existing, $lang, $value) {
                            $existing->setTranslation($lang->code, $value)->save();
                        });
                        $updated++;
                    }
                }
            }

            // For default language: humanize remaining keys where value == key
            if ($defaultLang && $lang->code === $defaultLang->code) {
                $all = Translation::all();
                $humanized = 0;
                foreach ($all as $t) {
                    $val = $t->getTranslation($lang->code);
                    if ($val === $t->key) {
                        $parts = explode('.', $t->key);
                        $humanized_value = ucwords(str_replace(['_', '-'], ' ', end($parts)));
                        if ($humanized_value !== $t->key) {
                            Translation::withoutEvents(fn () => $t->setTranslation($lang->code, $humanized_value)->save());
                            $humanized++;
                        }
                    }
                }
                $this->info("    Humanized: {$humanized} dot-notation keys");
            }

            $this->info("    Created: {$created}, Updated: {$updated}");
        }

        $this->clearCache();
        return 0;
    }

    /**
     * Dispatch batch translation jobs for missing keys.
     */
    protected function translateMissing(): int
    {
        // Clear rate limit
        Cache::forget('openai_rate_limit_until');
        Cache::forget('openai_rate_limit_hits');

        // Clear stale jobs
        DB::table('jobs')->delete();

        $defaultLang = Language::where('is_default', true)->first();
        $targets = Language::where('is_default', false)->where('is_active', true)->get();
        $langFilter = $this->option('lang');

        foreach ($targets as $lang) {
            if ($langFilter && $lang->code !== $langFilter) continue;

            $missing = Translation::where(function ($q) use ($lang) {
                $q->whereNull("text->{$lang->code}")
                  ->orWhere("text->{$lang->code}", '=', '');
            })->count();

            if ($missing === 0) {
                $this->info("{$lang->name}: fully translated!");
                continue;
            }

            $this->info("Dispatching batch job for {$lang->name} ({$missing} missing)...");
            dispatch(new BatchTranslateMissingKeys(
                localeCode: $lang->code,
                languageName: $lang->name,
                chunkSize: 15,
                delaySeconds: 2,
            ));
        }

        $this->info('Run "php artisan queue:work --stop-when-empty" to process jobs.');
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
            Cache::forget('translations_' . $lang->code);
        }
        Cache::forget('translation_stats');
        Cache::forget('openai_rate_limit_until');
        Cache::forget('openai_rate_limit_hits');

        $this->info('Translation caches cleared!');
        return 0;
    }

    // ─── Helpers ────────────────────────

    protected function flattenArray(array $arr, string $prefix = ''): array
    {
        $result = [];
        foreach ($arr as $key => $value) {
            $fullKey = $prefix !== '' ? "{$prefix}.{$key}" : (string) $key;
            if (is_array($value)) {
                $result = array_merge($result, $this->flattenArray($value, $fullKey));
            } elseif (is_string($value) && $value !== '') {
                $result[$fullKey] = $value;
            }
        }
        return $result;
    }
}
