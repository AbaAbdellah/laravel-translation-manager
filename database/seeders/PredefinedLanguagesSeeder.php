<?php

namespace AbaAbdellah\TranslationManager\Database\Seeders;

use AbaAbdellah\TranslationManager\Models\Language;
use Illuminate\Database\Seeder;

class PredefinedLanguagesSeeder extends Seeder
{
    public function run(): void
    {
        foreach (config('translation-manager.predefined_languages', []) as $language) {
            Language::firstOrCreate(
                ['code' => $language['code']],
                array_replace($language, ['is_default' => false])
            );
        }

        if (! Language::where('is_default', true)->exists()) {
            $default = Language::where('is_active', true)->where('code', config('app.locale'))->first()
                ?? Language::where('is_active', true)->orderBy('id')->first();
            $default?->update(['is_default' => true]);
        }

        $this->command?->info('Seeded the predefined languages.');
    }
}
