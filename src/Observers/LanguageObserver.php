<?php

namespace AbaAbdellah\TranslationManager\Observers;

use AbaAbdellah\TranslationManager\Jobs\BatchTranslateMissingKeys;
use AbaAbdellah\TranslationManager\Models\Language;
use AbaAbdellah\TranslationManager\Models\Translation;
use AbaAbdellah\TranslationManager\Services\TranslationScannerService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Gate;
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
            if (config('translation-manager.queue.auto_translate_on_activation')
                && config('openai.api_key')
                && (! auth()->check() || Gate::allows('translation-manager.translate'))) {
                $this->dispatchAutoTranslation($language);
            }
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
        app(TranslationScannerService::class)->hydrate(language: $language);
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
        $missing = Translation::missingFor($language->code)->count();

        if ($missing === 0) {
            Log::info("LanguageObserver: All translations already filled for [{$language->code}].");

            return;
        }

        Log::info("LanguageObserver: Auto-dispatching translation job for [{$language->code}] — {$missing} keys to translate.");

        dispatch(new BatchTranslateMissingKeys(
            localeCode: $language->code,
            languageName: $language->name,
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
     * Clear language-related caches.
     */
    private function clearCache(): void
    {
        Cache::forget('active_locales');
        Cache::forget('active_locales_list');
        Cache::forget('active_locales_codes');
        Cache::forget('default_locale');
        Cache::forget(Translation::statsCacheKey());
    }
}
