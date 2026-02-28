<?php

namespace AbaAbdellah\TranslationManager\Observers;

use AbaAbdellah\TranslationManager\Jobs\BatchTranslateMissingKeys;
use AbaAbdellah\TranslationManager\Models\Language;
use AbaAbdellah\TranslationManager\Models\Translation;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;

class LanguageObserver
{
    /**
     * Handle events after all transactions are committed.
     */
    public $afterCommit = true;

    /**
     * Handle the Language "updated" event.
     * When a language is activated, trigger auto-translation.
     */
    public function updated(Language $language): void
    {
        // If language was just activated, trigger translation
        if ($language->wasChanged('is_active') && $language->is_active) {
            $this->hydrateFromLangFiles($language);
            $this->dispatchAutoTranslation($language);
        }
        
        $this->clearCache();
    }

    /**
     * Handle the Language "saved" event (created or updated).
     */
    public function saved(Language $language): void
    {
        $this->clearCache();
    }

    /**
     * Handle the Language "deleted" event.
     * Clean up the locale key from all translations' JSON text.
     */
    public function deleted(Language $language): void
    {
        $this->removeLocaleFromTranslations($language->code);
        $this->clearCache();
    }

    /**
     * Load lang files for the new locale and fill existing translations'
     * text JSON with the values.
     */
    private function hydrateFromLangFiles(Language $language): void
    {
        $langValues = $this->loadLangFiles($language->code);

        if (empty($langValues)) {
            Log::info("LanguageObserver: No lang files found for [{$language->code}].");
            return;
        }

        $filled = 0;
        foreach ($langValues as $key => $value) {
            $translation = Translation::where('key', $key)->first();
            if ($translation) {
                $translation->setTranslation($language->code, $value)->save();
                $filled++;
            }
        }

        Log::info("LanguageObserver: Filled {$filled} translations for [{$language->code}] from lang files.");
    }

    /**
     * Dispatch auto-translation job for newly activated language.
     */
    private function dispatchAutoTranslation(Language $language): void
    {
        if ($language->is_default) {
            return;
        }

        // Count missing translations
        $missing = Translation::where(function ($q) use ($language) {
            $q->whereNull("text->{$language->code}")
              ->orWhere("text->{$language->code}", '=', '');
        })->count();

        if ($missing === 0) {
            Log::info("LanguageObserver: All translations already filled for [{$language->code}].");
            return;
        }

        Log::info("LanguageObserver: Auto-dispatching translation job for [{$language->code}] — {$missing} keys to translate.");

        dispatch(new BatchTranslateMissingKeys(
            localeCode: $language->code,
            languageName: $language->name,
            chunkSize: 15,
            delaySeconds: 1,
        ));
    }

    /**
     * Remove a locale's key from all translations when a language is deleted.
     * Uses chunked processing to avoid loading all translations into memory.
     */
    private function removeLocaleFromTranslations(string $code): void
    {
        $cleaned = 0;

        Translation::whereNotNull("text->{$code}")
            ->chunkById(200, function ($translations) use ($code, &$cleaned) {
                foreach ($translations as $translation) {
                    $text = $translation->text ?? [];
                    if (array_key_exists($code, $text)) {
                        unset($text[$code]);
                        $translation->update(['text' => $text]);
                        $cleaned++;
                    }
                }
            });

        Log::info("LanguageObserver: Removed '{$code}' from {$cleaned} translation rows.");
    }

    /**
     * Load translations from lang/{code}.json and lang/{code}/*.php files.
     */
    private function loadLangFiles(string $code): array
    {
        $values = [];

        $jsonPath = lang_path("{$code}.json");
        if (File::exists($jsonPath)) {
            $decoded = json_decode(File::get($jsonPath), true);
            if (is_array($decoded)) {
                $values = $this->flattenArray($decoded);
            }
        }

        $phpDir = lang_path($code);
        if (File::isDirectory($phpDir)) {
            foreach (File::glob("{$phpDir}/*.php") as $phpFile) {
                $group = pathinfo($phpFile, PATHINFO_FILENAME);
                $data = include $phpFile;
                if (is_array($data)) {
                    $values = array_merge($values, $this->flattenArray($data, $group));
                }
            }
        }

        return $values;
    }

    private function flattenArray(array $array, string $prefix = ''): array
    {
        $result = [];
        foreach ($array as $key => $value) {
            $fullKey = $prefix !== '' ? "{$prefix}.{$key}" : $key;
            if (is_array($value)) {
                $result = array_merge($result, $this->flattenArray($value, $fullKey));
            } elseif (is_string($value) && $value !== '') {
                $result[$fullKey] = $value;
            }
        }
        return $result;
    }

    /**
     * Clear language-related caches.
     */
    private function clearCache(): void
    {
        Cache::forget('active_locales');
        Cache::forget('active_locales_list');
        Cache::forget('active_locales_codes');
        Cache::forget('default_locale');
        Cache::forget('translation_stats');
    }
}
