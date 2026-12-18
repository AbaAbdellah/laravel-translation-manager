<?php

namespace AbaAbdellah\TranslationManager\Tests;

use AbaAbdellah\TranslationManager\Filament\Resources\Languages\LanguageResource;
use AbaAbdellah\TranslationManager\Filament\Resources\Languages\Pages\ListLanguages;
use AbaAbdellah\TranslationManager\Filament\Resources\Translations\Pages\ManageTranslations;
use AbaAbdellah\TranslationManager\Filament\Resources\Translations\TranslationResource;
use AbaAbdellah\TranslationManager\Models\Language;
use AbaAbdellah\TranslationManager\Models\Translation;
use Filament\Facades\Filament;
use Illuminate\Auth\GenericUser;
use Illuminate\Support\Facades\Gate;
use Livewire\Livewire;

final class FilamentAuthorizationTest extends TestCase
{
    public function test_panel_denies_access_by_default_and_keeps_read_only_operations_read_only(): void
    {
        $this->migratePackage();
        $english = Language::create(['code' => 'en', 'name' => 'English', 'flag' => 'us', 'is_active' => true, 'is_default' => true]);
        $french = Language::create(['code' => 'fr', 'name' => 'French', 'flag' => 'fr', 'is_active' => true]);
        Translation::updateTranslationFor('welcome', 'en', 'Welcome');
        $translation = Translation::where('key', 'welcome')->sole();
        $panel = Filament::getPanel('translation-test');
        Filament::setCurrentPanel($panel);

        self::assertSame([LanguageResource::class, TranslationResource::class], $panel->getResources());

        Livewire::actingAs(new GenericUser(['id' => 1]));
        Livewire::test(ManageTranslations::class)->assertForbidden();
        Livewire::test(ListLanguages::class)->assertForbidden();

        Gate::define('translation-manager.view', fn (GenericUser $user) => $user->id === 1);
        Livewire::test(ListLanguages::class)->assertOk()
            ->assertCanSeeTableRecords([$english, $french])
            ->assertTableColumnDisabled('is_active', $french);
        $page = Livewire::test(ManageTranslations::class)->assertOk()
            ->assertCanSeeTableRecords([$translation])
            ->assertTableColumnStateSet('lang_en', 'Welcome', $translation)
            ->assertTableActionHidden('scan_codebase')
            ->assertTableActionHidden('publish_files')
            ->assertTableActionHidden('ai_batch_translate')
            ->assertTableBulkActionHidden('delete');
        self::assertTrue($page->instance()->getTable()->getColumn('lang_en')->isDisabled());

        Gate::define('translation-manager.publish', fn (GenericUser $user) => $user->id === 1);
        Livewire::test(ManageTranslations::class)->assertTableActionVisible('publish_files');

        Gate::define('translation-manager.edit', fn (GenericUser $user) => $user->id === 1);
        Livewire::test(ManageTranslations::class)
            ->assertTableColumnEnabled('lang_fr', $translation)
            ->call('updateTableColumnState', 'lang_fr', (string) $translation->getKey(), 'Bienvenue');
        self::assertSame('Bienvenue', $translation->fresh()->getTranslation('fr'));

        Livewire::test(ListLanguages::class)
            ->assertTableColumnEnabled('is_default', $french)
            ->call('updateTableColumnState', 'is_default', (string) $french->getKey(), true);
        self::assertTrue($french->fresh()->is_default);
        self::assertFalse($english->fresh()->is_default);
    }
}
