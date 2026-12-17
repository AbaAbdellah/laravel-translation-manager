<?php

namespace AbaAbdellah\TranslationManager\Filament;

use AbaAbdellah\TranslationManager\Filament\Resources\Languages\LanguageResource;
use AbaAbdellah\TranslationManager\Filament\Resources\Translations\TranslationResource;
use Filament\Contracts\Plugin;
use Filament\Panel;

class TranslationManagerPlugin implements Plugin
{
    public function getId(): string
    {
        return 'translation-manager';
    }

    public function register(Panel $panel): void
    {
        $panel->resources([LanguageResource::class, TranslationResource::class]);
    }

    public function boot(Panel $panel): void {}
}
