<?php

namespace AbaAbdellah\TranslationManager\Filament\Resources\Languages;

use AbaAbdellah\TranslationManager\Filament\Resources\Languages\Pages\CreateLanguage;
use AbaAbdellah\TranslationManager\Filament\Resources\Languages\Pages\EditLanguage;
use AbaAbdellah\TranslationManager\Filament\Resources\Languages\Pages\ListLanguages;
use AbaAbdellah\TranslationManager\Filament\Resources\Languages\Schemas\LanguageForm;
use AbaAbdellah\TranslationManager\Filament\Resources\Languages\Tables\LanguagesTable;
use AbaAbdellah\TranslationManager\Models\Language;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;

class LanguageResource extends Resource
{
    protected static ?string $model = Language::class;

    protected static ?string $recordTitleAttribute = 'name';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::Language;

    public static function getModelLabel(): string
    {
        return __('admin.language.resource.label');
    }

    public static function getPluralModelLabel(): string
    {
        return __('admin.language.resource.plural_label');
    }

    public static function getNavigationLabel(): string
    {
        return __('admin.language.resource.navigation_label');
    }

    public static function getNavigationGroup(): ?string
    {
        return __('admin.navigation_groups.system');
    }

    public static function form(Schema $schema): Schema
    {
        return LanguageForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return LanguagesTable::configure($table);
    }

    public static function getRelations(): array
    {
        return [
            //
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListLanguages::route('/'),
        ];
    }
}
