<?php

namespace AbaAbdellah\TranslationManager\Services;

use AbaAbdellah\TranslationManager\Models\Language;
use AbaAbdellah\TranslationManager\Models\Translation;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use LogicException;
use Symfony\Component\Finder\Finder;

class TranslationScannerService
{
    protected array $directories = [
        'app',
        'resources/js',
        'resources/views',
        'routes',
    ];

    protected array $excludeKeys = [
        'config',
        'layouts',
    ];

    /**
     * Scan the codebase for translation keys and sync with DB.
     */
    public function scanAndSync(bool $clean = false, bool $autoTranslate = false, bool $mergeLangFiles = true): int
    {
        if ($clean) {
            if ($autoTranslate || ! Language::where('is_default', true)->where('is_active', true)->exists()) {
                throw new LogicException('A clean scan requires an active default language and AI translation to be disabled.');
            }

            return (new Translation)->getConnection()->transaction(function () use ($mergeLangFiles) {
                Translation::query()->delete();

                return $this->scanAndSync(mergeLangFiles: $mergeLangFiles);
            });
        }

        $langJsonTranslations = $mergeLangFiles ? $this->loadLangJsonTranslations() : [];

        if ($mergeLangFiles && ! empty($langJsonTranslations)) {
            $this->mergeLangJsonTranslations($langJsonTranslations);
        }

        $keys = $this->findKeysInCode();
        $defaultLanguage = Language::where('is_default', true)->where('is_active', true)->first();
        $activeLanguages = Language::where('is_active', true)->get();

        if (! $defaultLanguage) {
            return 0;
        }

        $defaultCode = $defaultLanguage->code;
        $newKeysCount = 0;
        $aiService = $autoTranslate ? app(TranslationAiService::class) : null;
        $pendingTranslations = []; // Collect keys for batch translation

        foreach ($keys as $key) {
            $exists = Translation::where('key', $key)->exists();

            if (! $exists) {
                $group = explode('.', $key)[0] ?? 'general';
                $scope = Translation::detectScope($key);
                $text = [];

                // Set default language value
                $jsonDefault = $langJsonTranslations[$defaultCode][$key] ?? null;
                $baseValue = $key;

                if (! empty($jsonDefault)) {
                    $baseValue = $jsonDefault;
                } elseif ($autoTranslate && $aiService && $this->looksLikeTechnicalKey($key)) {
                    $context = "Key: {$key}, Group: {$group}";
                    $baseValue = $aiService->guessFromKey($key, $context) ?? $key;
                }

                $text[$defaultCode] = $baseValue;

                // Fill values from lang files for other languages
                foreach ($activeLanguages as $lang) {
                    if ($lang->id === $defaultLanguage->id) {
                        continue;
                    }

                    $jsonValue = $langJsonTranslations[$lang->code][$key] ?? null;
                    if (! empty($jsonValue)) {
                        $text[$lang->code] = $jsonValue;
                    } elseif ($autoTranslate) {
                        $pendingTranslations[$lang->code][$key] = $baseValue;
                    }
                }

                Translation::create([
                    'key' => $key,
                    'key_group' => $group,
                    'scope' => $scope,
                    'text' => $text,
                ]);
                $newKeysCount++;
            }
        }

        // ── Backfill missing locale codes in existing translations ──
        // When a new language is added, existing rows won't have its
        // code in the JSON text column. Fill from lang files or mark
        // for AI translation.
        $activeCodes = $activeLanguages->pluck('code')->toArray();
        $allTranslations = Translation::all();

        foreach ($allTranslations as $translation) {
            $text = $translation->text ?? [];
            $dirty = false;

            foreach ($activeCodes as $code) {
                if (! empty($text[$code] ?? '')) {
                    continue; // already has a value
                }

                // Try lang file value first
                $langValue = $langJsonTranslations[$code][$translation->key] ?? null;
                if (! empty($langValue)) {
                    $text[$code] = $langValue;
                    $dirty = true;
                } elseif ($code !== $defaultCode) {
                    // Queue for AI translation if enabled
                    if ($autoTranslate) {
                        $source = $text[$defaultCode] ?? $translation->key;
                        $pendingTranslations[$code][$translation->key] = $source;
                    }
                }
            }

            if ($dirty) {
                $translation->update(['text' => $text]);
            }
        }

        // ── Batch-translate all pending keys per language ────────
        if ($autoTranslate && $aiService && ! empty($pendingTranslations)) {
            foreach ($pendingTranslations as $langCode => $items) {
                if ($aiService->isRateLimited()) {
                    break;
                }

                $lang = $activeLanguages->firstWhere('code', $langCode);
                if (! $lang) {
                    continue;
                }

                $translated = $aiService->translateBatch($items, $lang->name, 'Scanner auto-translate');

                foreach (array_intersect_key($translated, $items) as $tKey => $tValue) {
                    if (is_string($tValue) && $tValue !== '') {
                        Translation::updateTranslationFor($tKey, $langCode, $tValue);
                    }
                }
            }
        }

        // Bust the stats cache
        Cache::forget('translation_stats');

        return $newKeysCount;
    }

    /**
     * Check if a key looks like a technical dot-notation key
     * (e.g. 'frontend.nav.services') vs. a natural language string
     * (e.g. 'Welcome to our website').
     */
    protected function looksLikeTechnicalKey(string $key): bool
    {
        // Contains dots or underscores AND no spaces → technical key
        return ! str_contains($key, ' ')
            && (str_contains($key, '.') || str_contains($key, '_'));
    }

    /**
     * Load lang/*.json AND lang/{locale}/*.php translations keyed by locale code.
     * Flattens nested structures into dot-notation keys.
     * DB remains source of truth; lang file values are used only when DB is missing/empty.
     */
    protected function loadLangJsonTranslations(): array
    {
        $languages = Language::all();
        $byLocale = [];

        foreach ($languages as $lang) {
            $merged = [];

            // 1. Load JSON file (e.g. lang/en.json)
            $jsonPath = lang_path("{$lang->code}.json");
            if (File::exists($jsonPath)) {
                $decoded = json_decode(File::get($jsonPath), true);
                if (is_array($decoded)) {
                    $merged = $this->flattenArray($decoded);
                }
            }

            // 2. Load PHP files (e.g. lang/en/admin.php, lang/en/frontend.php)
            $phpDir = lang_path($lang->code);
            if (File::isDirectory($phpDir)) {
                $phpFiles = File::glob($phpDir.'/*.php');
                foreach ($phpFiles as $phpFile) {
                    $group = pathinfo($phpFile, PATHINFO_FILENAME);
                    $data = include $phpFile;
                    if (is_array($data)) {
                        $flattened = $this->flattenArray($data, $group);
                        // PHP file values take priority (they're more specific)
                        $merged = array_merge($merged, $flattened);
                    }
                }
            }

            if (! empty($merged)) {
                $byLocale[$lang->code] = $merged;
            }
        }

        return $byLocale;
    }

    /**
     * Recursively flatten a nested array into dot-notation keys.
     * e.g. ['frontend' => ['nav' => ['home' => 'Home']]] → ['frontend.nav.home' => 'Home']
     * Also keeps flat string keys at the top level.
     */
    protected function flattenArray(array $array, string $prefix = ''): array
    {
        $result = [];

        foreach ($array as $key => $value) {
            $fullKey = $prefix !== '' ? "{$prefix}.{$key}" : $key;

            if (is_array($value)) {
                // Recurse into nested structures
                $result = array_merge($result, $this->flattenArray($value, $fullKey));
            } elseif (is_string($value) && $value !== '') {
                $result[$fullKey] = $value;
            }
        }

        return $result;
    }

    /**
     * Merge lang file values into DB without overwriting existing non-empty values.
     */
    protected function mergeLangJsonTranslations(array $translationsByLocale): void
    {
        foreach ($translationsByLocale as $locale => $translations) {
            foreach ($translations as $key => $value) {
                if (! is_string($key) || ! is_string($value) || $value === '') {
                    continue;
                }

                $existing = Translation::where('key', $key)->first();

                if (! $existing) {
                    $group = explode('.', $key)[0] ?? 'general';
                    Translation::create([
                        'key' => $key,
                        'key_group' => $group,
                        'scope' => Translation::detectScope($key),
                        'text' => [$locale => $value],
                    ]);

                    continue;
                }

                // Only fill if this locale is empty in the JSON
                $currentValue = $existing->getTranslation($locale);
                $isEffectivelyEmpty = empty($currentValue) || $currentValue === $existing->key;

                if ($isEffectivelyEmpty) {
                    $existing->setTranslation($locale, $value)->save();
                }
            }
        }
    }

    /**
     * Use Regex to find keys in the filesystem.
     * Supports both dot-notation keys AND natural language strings.
     */
    protected function findKeysInCode(): array
    {
        $finder = new Finder;

        $scanDirs = [];
        foreach ($this->directories as $dir) {
            $path = base_path($dir);
            if (File::isDirectory($path)) {
                $scanDirs[] = $path;
            }
        }

        if (empty($scanDirs)) {
            return [];
        }

        $finder->in($scanDirs)
            ->name('*.{php,vue,ts,js}')
            ->exclude(['node_modules', 'vendor', 'public', 'storage', 'build'])
            ->files();

        $keys = [];

        // ── Pattern Group 1: Dot-notation keys (e.g. 'frontend.nav.home') ──
        $dotPatterns = [
            '/__\(\s*[\'"]([a-zA-Z0-9._-]+?)[\'"]\s*[\),]/',
            '/trans\(\s*[\'"]([a-zA-Z0-9._-]+?)[\'"]\s*[\),]/',
            '/@lang\(\s*[\'"]([a-zA-Z0-9._-]+?)[\'"]\s*\)/',
            '/Lang::get\(\s*[\'"]([a-zA-Z0-9._-]+?)[\'"]\s*[\),]/',
            '/\$t\(\s*[\'"]([a-zA-Z0-9._-]+?)[\'"]\s*[\),]/',
        ];

        // ── Pattern Group 2: Natural language strings (e.g. 'Welcome to our site') ──
        // These capture strings that contain spaces (clearly human-readable).
        $naturalPatterns = [
            '/__\(\s*[\'"]([^\'"\n]{3,200})[\'"]\s*[\),]/',
            '/trans\(\s*[\'"]([^\'"\n]{3,200})[\'"]\s*[\),]/',
            '/@lang\(\s*[\'"]([^\'"\n]{3,200})[\'"]\s*\)/',
            '/\$t\(\s*[\'"]([^\'"\n]{3,200})[\'"]\s*[\),]/',
        ];

        foreach ($finder as $file) {
            $content = $file->getContents();

            // Process dot-notation keys
            foreach ($dotPatterns as $pattern) {
                if (preg_match_all($pattern, $content, $matches)) {
                    foreach ($matches[1] as $key) {
                        if ($this->isValidDotKey($key)) {
                            $keys[] = $key;
                        }
                    }
                }
            }

            // Process natural language strings
            foreach ($naturalPatterns as $pattern) {
                if (preg_match_all($pattern, $content, $matches)) {
                    foreach ($matches[1] as $key) {
                        if ($this->isValidNaturalKey($key)) {
                            $keys[] = $key;
                        }
                    }
                }
            }
        }

        return array_unique($keys);
    }

    /**
     * Validate a dot-notation translation key.
     */
    protected function isValidDotKey(string $key): bool
    {
        if (strlen($key) < 2 || strlen($key) > 255) {
            return false;
        }

        $group = explode('.', $key)[0];
        if (in_array($key, $this->excludeKeys) || in_array($group, $this->excludeKeys)) {
            return false;
        }

        // Must not look like a file path
        if (str_contains($key, '/') || str_contains($key, '://')) {
            return false;
        }

        // Single word without dots — likely CSS class or variable, skip
        if (preg_match('/^[a-z0-9-]+$/', $key) && ! str_contains($key, '.')) {
            return false;
        }

        return true;
    }

    /**
     * Validate a natural language translation key.
     */
    protected function isValidNaturalKey(string $key): bool
    {
        // Must contain at least one space (to distinguish from dot-keys / variables)
        if (! str_contains($key, ' ')) {
            return false;
        }

        if (strlen($key) < 3 || strlen($key) > 200) {
            return false;
        }

        // Skip things that look like code or HTML
        if (preg_match('/[{}<>\\\\]/', $key)) {
            return false;
        }

        // Skip if it's a file path or URL
        if (str_contains($key, '/') && str_contains($key, '.')) {
            return false;
        }

        // Skip CSS-like content
        if (str_contains($key, ':') && str_contains($key, ';')) {
            return false;
        }

        // Skip if starts with $ (variable interpolation)
        if (str_starts_with($key, '$')) {
            return false;
        }

        return true;
    }
}
