<?php

namespace AbaAbdellah\TranslationManager\Database\Seeders;

use AbaAbdellah\TranslationManager\Models\Language;
use Illuminate\Database\Seeder;

class PredefinedLanguagesSeeder extends Seeder
{
    /**
     * World languages with their ISO codes, names, and flag codes.
     * Users can activate/deactivate these languages.
     */
    protected array $languages = [
        ['code' => 'en', 'name' => 'English',           'flag' => 'us', 'is_active' => true, 'is_default' => true],
        ['code' => 'fr', 'name' => 'Français',          'flag' => 'fr', 'is_active' => true, 'is_default' => false],
        ['code' => 'ar', 'name' => 'العربية',           'flag' => 'sa', 'is_active' => true, 'is_default' => false],
        ['code' => 'es', 'name' => 'Español',           'flag' => 'es', 'is_active' => false, 'is_default' => false],
        ['code' => 'de', 'name' => 'Deutsch',           'flag' => 'de', 'is_active' => false, 'is_default' => false],
        ['code' => 'it', 'name' => 'Italiano',          'flag' => 'it', 'is_active' => false, 'is_default' => false],
        ['code' => 'pt', 'name' => 'Português',         'flag' => 'br', 'is_active' => false, 'is_default' => false],
        ['code' => 'nl', 'name' => 'Nederlands',        'flag' => 'nl', 'is_active' => false, 'is_default' => false],
        ['code' => 'ru', 'name' => 'Русский',           'flag' => 'ru', 'is_active' => false, 'is_default' => false],
        ['code' => 'zh', 'name' => '中文',               'flag' => 'cn', 'is_active' => false, 'is_default' => false],
        ['code' => 'ja', 'name' => '日本語',             'flag' => 'jp', 'is_active' => false, 'is_default' => false],
        ['code' => 'ko', 'name' => '한국어',             'flag' => 'kr', 'is_active' => false, 'is_default' => false],
        ['code' => 'tr', 'name' => 'Türkçe',            'flag' => 'tr', 'is_active' => false, 'is_default' => false],
        ['code' => 'pl', 'name' => 'Polski',            'flag' => 'pl', 'is_active' => false, 'is_default' => false],
        ['code' => 'uk', 'name' => 'Українська',        'flag' => 'ua', 'is_active' => false, 'is_default' => false],
        ['code' => 'sv', 'name' => 'Svenska',           'flag' => 'se', 'is_active' => false, 'is_default' => false],
        ['code' => 'da', 'name' => 'Dansk',             'flag' => 'dk', 'is_active' => false, 'is_default' => false],
        ['code' => 'fi', 'name' => 'Suomi',             'flag' => 'fi', 'is_active' => false, 'is_default' => false],
        ['code' => 'no', 'name' => 'Norsk',             'flag' => 'no', 'is_active' => false, 'is_default' => false],
        ['code' => 'cs', 'name' => 'Čeština',           'flag' => 'cz', 'is_active' => false, 'is_default' => false],
        ['code' => 'ro', 'name' => 'Română',            'flag' => 'ro', 'is_active' => false, 'is_default' => false],
        ['code' => 'hu', 'name' => 'Magyar',            'flag' => 'hu', 'is_active' => false, 'is_default' => false],
        ['code' => 'el', 'name' => 'Ελληνικά',          'flag' => 'gr', 'is_active' => false, 'is_default' => false],
        ['code' => 'he', 'name' => 'עברית',             'flag' => 'il', 'is_active' => false, 'is_default' => false],
        ['code' => 'hi', 'name' => 'हिन्दी',              'flag' => 'in', 'is_active' => false, 'is_default' => false],
        ['code' => 'bn', 'name' => 'বাংলা',              'flag' => 'bd', 'is_active' => false, 'is_default' => false],
        ['code' => 'th', 'name' => 'ไทย',               'flag' => 'th', 'is_active' => false, 'is_default' => false],
        ['code' => 'vi', 'name' => 'Tiếng Việt',        'flag' => 'vn', 'is_active' => false, 'is_default' => false],
        ['code' => 'id', 'name' => 'Bahasa Indonesia',  'flag' => 'id', 'is_active' => false, 'is_default' => false],
        ['code' => 'ms', 'name' => 'Bahasa Melayu',     'flag' => 'my', 'is_active' => false, 'is_default' => false],
        ['code' => 'sw', 'name' => 'Kiswahili',         'flag' => 'ke', 'is_active' => false, 'is_default' => false],
        ['code' => 'am', 'name' => 'አማርኛ',              'flag' => 'et', 'is_active' => false, 'is_default' => false],
        ['code' => 'fa', 'name' => 'فارسی',             'flag' => 'ir', 'is_active' => false, 'is_default' => false],
        ['code' => 'ur', 'name' => 'اردو',              'flag' => 'pk', 'is_active' => false, 'is_default' => false],
        ['code' => 'tl', 'name' => 'Filipino',          'flag' => 'ph', 'is_active' => false, 'is_default' => false],
        ['code' => 'bg', 'name' => 'Български',         'flag' => 'bg', 'is_active' => false, 'is_default' => false],
        ['code' => 'hr', 'name' => 'Hrvatski',          'flag' => 'hr', 'is_active' => false, 'is_default' => false],
        ['code' => 'sk', 'name' => 'Slovenčina',        'flag' => 'sk', 'is_active' => false, 'is_default' => false],
        ['code' => 'sl', 'name' => 'Slovenščina',       'flag' => 'si', 'is_active' => false, 'is_default' => false],
        ['code' => 'sr', 'name' => 'Српски',            'flag' => 'rs', 'is_active' => false, 'is_default' => false],
        ['code' => 'ca', 'name' => 'Català',            'flag' => 'es', 'is_active' => false, 'is_default' => false],
        ['code' => 'lt', 'name' => 'Lietuvių',          'flag' => 'lt', 'is_active' => false, 'is_default' => false],
        ['code' => 'lv', 'name' => 'Latviešu',          'flag' => 'lv', 'is_active' => false, 'is_default' => false],
        ['code' => 'et', 'name' => 'Eesti',             'flag' => 'ee', 'is_active' => false, 'is_default' => false],
    ];

    public function run(): void
    {
        foreach ($this->languages as $language) {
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
