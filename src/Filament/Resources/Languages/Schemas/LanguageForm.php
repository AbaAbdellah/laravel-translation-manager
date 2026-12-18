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
        return collect(config('translation-manager.predefined_languages', []))->keyBy('code')->all();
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
