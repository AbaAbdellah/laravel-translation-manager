<?php

namespace AbaAbdellah\TranslationManager\Tests;

use AbaAbdellah\TranslationManager\Filament\TranslationManagerPlugin;
use Filament\Panel;
use Filament\PanelProvider;

class TestPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->id('translation-test')
            ->path('translation-test')
            ->plugin(new TranslationManagerPlugin);
    }
}
