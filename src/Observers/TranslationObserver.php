<?php

namespace AbaAbdellah\TranslationManager\Observers;

use AbaAbdellah\TranslationManager\Models\Language;
use AbaAbdellah\TranslationManager\Models\Translation;
use Illuminate\Support\Facades\Cache;

class TranslationObserver
{
    /**
     * Handle the Translation "saving" event.
     */
    public function saving(Translation $translation): void
    {
        if ($translation->key) {
            $group = explode('.', $translation->key)[0] ?? 'Other';
            $translation->key_group = $group;
        }
    }

    /**
     * Handle the Translation "saved" event.
     */
    public function saved(Translation $translation): void
    {
        $this->clearTranslationCaches();
    }

    /**
     * Handle the Translation "deleted" event.
     */
    public function deleted(Translation $translation): void
    {
        $this->clearTranslationCaches();
    }

    /**
     * Clear all locale-specific translation caches + stats.
     */
    private function clearTranslationCaches(): void
    {
        foreach (Language::where('is_active', true)->pluck('code') as $code) {
            Cache::forget('translations_'.$code);
        }
        Cache::forget(Translation::statsCacheKey());
    }
}
