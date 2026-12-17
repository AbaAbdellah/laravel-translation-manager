<?php

namespace AbaAbdellah\TranslationManager\Filament\Resources\Languages\Pages;

use AbaAbdellah\TranslationManager\Filament\Resources\Languages\LanguageResource;
use Filament\Resources\Pages\ListRecords;

class ListLanguages extends ListRecords
{
    protected static string $resource = LanguageResource::class;

    public function getHeading(): string
    {
        return 'Languages';
    }

    public function getSubheading(): ?string
    {
        return 'Activate the languages you want to manage and select an active default language.';
    }

    protected function getHeaderActions(): array
    {
        return [];
    }
}
