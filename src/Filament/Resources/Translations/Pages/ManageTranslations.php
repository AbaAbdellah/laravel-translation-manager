<?php

namespace AbaAbdellah\TranslationManager\Filament\Resources\Translations\Pages;

use AbaAbdellah\TranslationManager\Filament\Resources\Translations\TranslationResource;
use Filament\Actions\Action;
use Filament\Resources\Pages\ManageRecords;

class ManageTranslations extends ManageRecords
{
    protected static string $resource = TranslationResource::class;

    protected function getHeaderActions(): array
    {
        return [
            // Get the scan action from the resource
            ...TranslationResource::getHeaderScanAction(),
        ];
    }
}
