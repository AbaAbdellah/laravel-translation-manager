<?php

namespace App\Filament\Resources\Languages\Pages;

use App\Filament\Resources\Languages\LanguageResource;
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
        return 'Toggle languages ON to activate and auto-translate. Make sure queue worker is running: php artisan queue:work';
    }

    protected function getHeaderActions(): array
    {
        return [];
    }
}
