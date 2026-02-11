<?php

namespace AbaAbdellah\TranslationManager\Services;

use AbaAbdellah\TranslationManager\Models\Language;
use AbaAbdellah\TranslationManager\Models\Translation;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;

class TranslationFileService
{
    /**
     * Export database translations to lang/*.json files.
     * Creates a timestamped backup of existing files before overwriting.
     */
    public function publish(): int
    {
        $languages = Language::where('is_active', true)->get();
        $allTranslations = Translation::all();
        $filesWritten = 0;

        foreach ($languages as $lang) {
            $translations = $allTranslations
                ->mapWithKeys(fn (Translation $t) => [$t->key => $t->getTranslation($lang->code)])
                ->filter(fn ($value) => $value !== '' && $value !== null)
                ->toArray();

            if (empty($translations)) {
                continue;
            }

            // Sort keys for deterministic output (easier diffs)
            ksort($translations);

            $langPath = lang_path("{$lang->code}.json");

            // Ensure lang directory exists
            if (!File::isDirectory(dirname($langPath))) {
                File::makeDirectory(dirname($langPath), 0755, true);
            }

            // Backup existing file before overwriting
            if (File::exists($langPath)) {
                $backupDir = storage_path('app/translation-backups');
                if (!File::isDirectory($backupDir)) {
                    File::makeDirectory($backupDir, 0755, true);
                }

                $timestamp = now()->format('Y-m-d_His');
                $backupPath = "{$backupDir}/{$lang->code}_{$timestamp}.json";
                File::copy($langPath, $backupPath);
            }

            File::put(
                $langPath,
                json_encode($translations, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) . "\n"
            );
            $filesWritten++;
        }

        Log::info("Published {$filesWritten} translation files.");

        return $filesWritten;
    }
}
