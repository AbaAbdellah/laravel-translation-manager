<?php

namespace AbaAbdellah\TranslationManager;

use AbaAbdellah\TranslationManager\Console\Commands\TranslateCommand;
use AbaAbdellah\TranslationManager\Models\Language;
use AbaAbdellah\TranslationManager\Models\Translation;
use AbaAbdellah\TranslationManager\Observers\LanguageObserver;
use AbaAbdellah\TranslationManager\Observers\TranslationObserver;
use Filament\Support\Assets\AlpineComponent;
use Filament\Support\Assets\Asset;
use Filament\Support\Assets\Css;
use Filament\Support\Assets\Js;
use Filament\Support\Facades\FilamentAsset;
use Filament\Support\Facades\FilamentIcon;
use Illuminate\Filesystem\Filesystem;
use Livewire\Features\SupportTesting\Testable;
use Spatie\LaravelPackageTools\Package;
use Spatie\LaravelPackageTools\PackageServiceProvider;
use Spatie\LaravelPackageTools\Commands\InstallCommand;

class TranslationManagerServiceProvider extends PackageServiceProvider
{
    public static string $name = 'laravel-translation-manager';

    public static string $viewNamespace = 'translation-manager';

    public function configurePackage(Package $package): void
    {
        $package->name(static::$name)
            ->hasCommands($this->getCommands())
            ->hasMigrations($this->getMigrations())
            ->hasInstallCommand(function (InstallCommand $command) {
                $command
                    ->publishConfigFile()
                    ->publishMigrations()
                    ->askToRunMigrations()
                    ->askToStarRepoOnGitHub('abaabdellah/laravel-translation-manager');
            });

        $configFileName = $package->shortName();

        if (file_exists($package->basePath("/../config/{$configFileName}.php"))) {
            $package->hasConfigFile();
        }
    }

    public function packageRegistered(): void
    {
        // Register models
        $this->app->bind('translation', function () {
            return new Translation();
        });

        $this->app->bind('language', function () {
            return new Language();
        });
    }

    public function packageBooted(): void
    {
        // Register observers
        Translation::observe(TranslationObserver::class);
        Language::observe(LanguageObserver::class);

        // Asset Registration
        FilamentAsset::register(
            $this->getAssets(),
            $this->getAssetPackageName()
        );

        FilamentAsset::registerScriptData(
            $this->getScriptData(),
            $this->getAssetPackageName()
        );

        // Icon Registration
        FilamentIcon::register($this->getIcons());
    }

    protected function getAssetPackageName(): ?string
    {
        return 'abaabdellah/laravel-translation-manager';
    }

    /**
     * @return array<Asset>
     */
    protected function getAssets(): array
    {
        return [
            // AlpineComponent::make('translation-manager', __DIR__ . '/../resources/dist/components/translation-manager.js'),
            // Css::make('translation-manager-styles', __DIR__ . '/../resources/dist/translation-manager.css'),
            // Js::make('translation-manager-scripts', __DIR__ . '/../resources/dist/translation-manager.js'),
        ];
    }

    /**
     * @return array<class-string>
     */
    protected function getCommands(): array
    {
        return [
            TranslateCommand::class,
        ];
    }

    /**
     * @return array<string>
     */
    protected function getIcons(): array
    {
        return [];
    }

    /**
     * @return array<string>
     */
    protected function getRoutes(): array
    {
        return [];
    }

    /**
     * @return array<string, mixed>
     */
    protected function getScriptData(): array
    {
        return [];
    }

    /**
     * @return array<string>
     */
    protected function getMigrations(): array
    {
        return [
            'create_languages_table',
            'create_translations_table',
            'add_scope_to_translations_table',
        ];
    }
}
