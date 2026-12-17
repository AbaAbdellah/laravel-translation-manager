<?php

namespace AbaAbdellah\TranslationManager\Filament\Resources\Languages\Schemas;

use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Schema;

class LanguageForm
{
    /**
     * Common world languages with ISO 639-1 code and country flag code.
     * [label, language_code, flag_country_code]
     */
    public static function worldLanguages(): array
    {
        return [
            'en' => ['name' => 'English',    'flag' => 'us'],
            'fr' => ['name' => 'Français',   'flag' => 'fr'],
            'ar' => ['name' => 'العربية',    'flag' => 'sa'],
            'es' => ['name' => 'Español',    'flag' => 'es'],
            'de' => ['name' => 'Deutsch',    'flag' => 'de'],
            'it' => ['name' => 'Italiano',   'flag' => 'it'],
            'pt' => ['name' => 'Português',  'flag' => 'br'],
            'nl' => ['name' => 'Nederlands', 'flag' => 'nl'],
            'ru' => ['name' => 'Русский',    'flag' => 'ru'],
            'zh' => ['name' => '中文',        'flag' => 'cn'],
            'ja' => ['name' => '日本語',      'flag' => 'jp'],
            'ko' => ['name' => '한국어',      'flag' => 'kr'],
            'tr' => ['name' => 'Türkçe',     'flag' => 'tr'],
            'pl' => ['name' => 'Polski',     'flag' => 'pl'],
            'uk' => ['name' => 'Українська', 'flag' => 'ua'],
            'sv' => ['name' => 'Svenska',    'flag' => 'se'],
            'da' => ['name' => 'Dansk',      'flag' => 'dk'],
            'fi' => ['name' => 'Suomi',      'flag' => 'fi'],
            'no' => ['name' => 'Norsk',      'flag' => 'no'],
            'cs' => ['name' => 'Čeština',    'flag' => 'cz'],
            'ro' => ['name' => 'Română',     'flag' => 'ro'],
            'hu' => ['name' => 'Magyar',     'flag' => 'hu'],
            'el' => ['name' => 'Ελληνικά',   'flag' => 'gr'],
            'he' => ['name' => 'עברית',      'flag' => 'il'],
            'hi' => ['name' => 'हिन्दी',       'flag' => 'in'],
            'bn' => ['name' => 'বাংলা',       'flag' => 'bd'],
            'th' => ['name' => 'ไทย',        'flag' => 'th'],
            'vi' => ['name' => 'Tiếng Việt', 'flag' => 'vn'],
            'id' => ['name' => 'Bahasa Indonesia', 'flag' => 'id'],
            'ms' => ['name' => 'Bahasa Melayu',    'flag' => 'my'],
            'sw' => ['name' => 'Kiswahili',  'flag' => 'ke'],
            'am' => ['name' => 'አማርኛ',      'flag' => 'et'],
            'fa' => ['name' => 'فارسی',      'flag' => 'ir'],
            'ur' => ['name' => 'اردو',       'flag' => 'pk'],
            'tl' => ['name' => 'Filipino',   'flag' => 'ph'],
            'bg' => ['name' => 'Български',  'flag' => 'bg'],
            'hr' => ['name' => 'Hrvatski',   'flag' => 'hr'],
            'sk' => ['name' => 'Slovenčina', 'flag' => 'sk'],
            'sl' => ['name' => 'Slovenščina', 'flag' => 'si'],
            'sr' => ['name' => 'Српски',     'flag' => 'rs'],
            'ca' => ['name' => 'Català',     'flag' => 'es'],
            'lt' => ['name' => 'Lietuvių',   'flag' => 'lt'],
            'lv' => ['name' => 'Latviešu',   'flag' => 'lv'],
            'et' => ['name' => 'Eesti',      'flag' => 'ee'],
        ];
    }

    public static function configure(Schema $schema): Schema
    {
        $worldLanguages = self::worldLanguages();

        // Build select options: "Español (es)" etc.
        $selectOptions = collect($worldLanguages)
            ->mapWithKeys(fn ($data, $code) => [$code => "{$data['name']} ({$code})"])
            ->toArray();

        return $schema
            ->components([
                Select::make('code')
                    ->label(__('admin.language.fields.code'))
                    ->options($selectOptions)
                    ->searchable()
                    ->required()
                    ->unique(ignoreRecord: true)
                    ->live()
                    ->afterStateUpdated(function ($set, $state) use ($worldLanguages) {
                        if ($state && isset($worldLanguages[$state])) {
                            $set('name', $worldLanguages[$state]['name']);
                            $set('flag', $worldLanguages[$state]['flag']);
                        }
                    })
                    ->helperText('Select a language — name and flag will be filled automatically.'),
                TextInput::make('name')
                    ->label(__('admin.language.fields.name'))
                    ->required()
                    ->maxLength(255),
                TextInput::make('flag')
                    ->label(__('admin.language.fields.flag'))
                    ->placeholder('e.g. us, fr, gb')
                    ->helperText('Country code for flag icon (2-letter ISO)')
                    ->maxLength(5),
                Toggle::make('is_active')
                    ->label(__('admin.language.fields.is_active'))
                    ->default(true),
                Toggle::make('is_default')
                    ->label(__('admin.language.fields.is_default'))
                    ->default(false),
            ]);
    }
}
