<?php

namespace AbaAbdellah\TranslationManager\Tests;

use AbaAbdellah\TranslationManager\Filament\Resources\Languages\LanguageResource;
use AbaAbdellah\TranslationManager\Filament\Resources\Translations\Pages\ManageTranslations;
use AbaAbdellah\TranslationManager\Filament\Resources\Translations\TranslationResource;
use AbaAbdellah\TranslationManager\Filament\TranslationManagerPlugin;
use AbaAbdellah\TranslationManager\Models\Language;
use Filament\Facades\Filament;
use Filament\Panel;
use Illuminate\Auth\GenericUser;
use Illuminate\Support\Facades\Gate;
use Livewire\Livewire;

final class FilamentAuthorizationTest extends TestCase
{
    public function test_panel_denies_access_by_default_and_keeps_read_only_operations_read_only(): void
    {
        $this->migratePackage();
        Language::create(['code' => 'en', 'name' => 'English', 'is_active' => true, 'is_default' => true]);
        $panel = Panel::make()->id('translation-test')->plugin(new TranslationManagerPlugin);
        Filament::setCurrentPanel($panel);

        self::assertSame([LanguageResource::class, TranslationResource::class], $panel->getResources());

        Livewire::actingAs(new GenericUser(['id' => 1]));
        Livewire::test(ManageTranslations::class)->assertForbidden();

        Gate::define('translation-manager.view', fn (GenericUser $user) => $user->id === 1);
        $page = Livewire::test(ManageTranslations::class)->assertOk()
            ->assertTableActionHidden('scan_codebase')
            ->assertTableActionHidden('publish_files')
            ->assertTableActionHidden('ai_batch_translate')
            ->assertTableBulkActionHidden('delete');
        self::assertTrue($page->instance()->getTable()->getColumn('lang_en')->isDisabled());

        Gate::define('translation-manager.publish', fn (GenericUser $user) => $user->id === 1);
        Livewire::test(ManageTranslations::class)->assertTableActionVisible('publish_files');
    }
}
