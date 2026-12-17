<?php

namespace AbaAbdellah\TranslationManager\Filament\Resources\Languages;

use AbaAbdellah\TranslationManager\Filament\Resources\Languages\Pages\ListLanguages;
use AbaAbdellah\TranslationManager\Filament\Resources\Languages\Schemas\LanguageForm;
use AbaAbdellah\TranslationManager\Filament\Resources\Languages\Tables\LanguagesTable;
use AbaAbdellah\TranslationManager\Models\Language;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Support\Facades\Gate;

class LanguageResource extends Resource
{
    protected static ?string $model = Language::class;

    protected static ?string $recordTitleAttribute = 'name';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::Language;

    public static function canViewAny(): bool
    {
        return Gate::allows('translation-manager.view') && parent::canViewAny();
    }

    public static function getModelLabel(): string
    {
        return __('Language');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Languages');
    }

    public static function getNavigationLabel(): string
    {
        return __('Languages');
    }

    public static function getNavigationGroup(): ?string
    {
        return config('translation-manager.filament.navigation_group');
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
