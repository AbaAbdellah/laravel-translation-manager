<?php

namespace App\Filament\Resources\Languages\Pages;

use App\Filament\Resources\Languages\LanguageResource;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;

class CreateLanguage extends CreateRecord
{
    protected static string $resource = LanguageResource::class;

    protected function afterCreate(): void
    {
        Notification::make()
            ->success()
            ->title('Language created successfully!')
            ->body('Go to Languages table → Select this language → "🤖 AI Translate Missing" to start translation.')
            ->persistent()
            ->send();
    }
}
