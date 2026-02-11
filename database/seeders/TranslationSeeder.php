<?php

namespace AbaAbdellah\TranslationManager\Database\Seeders;

use AbaAbdellah\TranslationManager\Models\Language;
use AbaAbdellah\TranslationManager\Models\Translation;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\File;

class TranslationSeeder extends Seeder
{
    public function run(): void
    {
        $languages = Language::all();

        // Collect all translations per locale: ['en' => ['key' => 'value', ...], 'fr' => [...]]
        $allByLocale = [];

        foreach ($languages as $language) {
            $flat = [];

            // 1. Load JSON file (lang/{code}.json)
            $jsonPath = lang_path("{$language->code}.json");
            if (file_exists($jsonPath)) {
                $decoded = json_decode(file_get_contents($jsonPath), true);
                if (is_array($decoded)) {
                    $flat = array_merge($flat, $this->flattenArray($decoded));
                }
            }

            // 2. Load PHP files (lang/{code}/*.php)
            $phpDir = lang_path($language->code);
            if (File::isDirectory($phpDir)) {
                foreach (File::glob("{$phpDir}/*.php") as $phpFile) {
                    $group = pathinfo($phpFile, PATHINFO_FILENAME);
                    $data = include $phpFile;
                    if (is_array($data)) {
                        $flat = array_merge($flat, $this->flattenArray($data, $group));
                    }
                }
            }

            if (empty($flat)) {
                $this->command?->warn("No translation files found for {$language->code}");
                continue;
            }

            $allByLocale[$language->code] = $flat;
            $this->command?->info("Loaded " . count($flat) . " translations for {$language->name}");
        }

        // Collect all unique keys across all locales
        $allKeys = collect($allByLocale)
            ->flatMap(fn ($translations) => array_keys($translations))
            ->unique()
            ->values();

        // Create/update one row per key with JSON text
        $created = $updated = 0;
        foreach ($allKeys as $key) {
            $text = [];
            foreach ($allByLocale as $locale => $translations) {
                if (isset($translations[$key]) && $translations[$key] !== '') {
                    $text[$locale] = $translations[$key];
                }
            }

            $group = explode('.', $key)[0] ?? 'general';
            $scope = Translation::detectScope($key);

            $existing = Translation::where('key', $key)->first();
            if ($existing) {
                // Merge new values into existing text (don't overwrite non-empty)
                $merged = $existing->text ?? [];
                foreach ($text as $locale => $value) {
                    if (empty($merged[$locale] ?? '')) {
                        $merged[$locale] = $value;
                    }
                }
                $existing->update(['text' => $merged, 'scope' => $scope]);
                $updated++;
            } else {
                Translation::create([
                    'key'       => $key,
                    'key_group' => $group,
                    'scope'     => $scope,
                    'text'      => $text,
                ]);
                $created++;
            }
        }

        $this->command?->info("Seeder complete: {$created} created, {$updated} updated, {$allKeys->count()} total keys.");
    }

    /**
     * Flatten a multi-dimensional array into dot notation
     */
    private function flattenArray(array $array, string $prefix = ''): array
    {
        $result = [];

        foreach ($array as $key => $value) {
            $newKey = $prefix ? "{$prefix}.{$key}" : $key;

            if (is_array($value)) {
                $result = array_merge($result, $this->flattenArray($value, $newKey));
            } elseif (is_string($value) && $value !== '') {
                $result[$newKey] = $value;
            }
        }

        return $result;
    }
}
