<?php

namespace AbaAbdellah\TranslationManager;

use AbaAbdellah\TranslationManager\Console\Commands\TranslateCommand;
use AbaAbdellah\TranslationManager\Models\Language;
use AbaAbdellah\TranslationManager\Models\Translation;
use AbaAbdellah\TranslationManager\Observers\LanguageObserver;
use AbaAbdellah\TranslationManager\Observers\TranslationObserver;
use Spatie\LaravelPackageTools\Commands\InstallCommand;
use Spatie\LaravelPackageTools\Package;
use Spatie\LaravelPackageTools\PackageServiceProvider;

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
        // The deferred OpenAI provider expects the host's openai configuration.
        foreach (['api_key', 'organization'] as $key) {
            if (! config()->has("openai.$key")) {
                config(["openai.$key" => config("translation-manager.openai.$key")]);
            }
        }

        // Register models
        $this->app->bind('translation', function () {
            return new Translation;
        });

        $this->app->bind('language', function () {
            return new Language;
        });
    }

    public function packageBooted(): void
    {
        // Register observers
        Translation::observe(TranslationObserver::class);
        Language::observe(LanguageObserver::class);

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

    protected function getMigrations(): array
    {
        return [
            'create_languages_table',
            'create_translations_table',
            'align_translation_manager_schema',
        ];
    }
}
