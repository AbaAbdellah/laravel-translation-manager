<?php

namespace AbaAbdellah\TranslationManager\Filament\Resources\Translations;

use AbaAbdellah\TranslationManager\Filament\Resources\Translations\Pages\ManageTranslations;
use AbaAbdellah\TranslationManager\Jobs\BatchTranslateMissingKeys;
use AbaAbdellah\TranslationManager\Models\Language;
use AbaAbdellah\TranslationManager\Models\Translation;
use AbaAbdellah\TranslationManager\Services\TranslationAiService;
use AbaAbdellah\TranslationManager\Services\TranslationFileService;
use AbaAbdellah\TranslationManager\Services\TranslationScannerService;
use BackedEnum;
use UnitEnum;
use Filament\Actions\Action;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Actions\BulkAction;
use Filament\Tables\Columns\TextInputColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Grouping\Group;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

class TranslationResource extends Resource
{
    protected static ?string $model = Translation::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::Language;

    public static function getNavigationGroup(): ?string
    {
        return __('admin.navigation_groups.system');
    }

    public static function getEloquentQuery(): Builder
    {
        // With JSON column: one row per key, no language filtering needed.
        // Scope filtering is handled by the table filter (defaults to 'user').
        return parent::getEloquentQuery();
    }

    public static function getModelLabel(): string
    {
        return 'Translation Workdesk';
    }

    public static function table(Table $table): Table
    {
        $languages = Language::where('is_active', true)->get();

        $columns = [
            \Filament\Tables\Columns\IconColumn::make('status')
                ->label('')
                ->icon(fn (Translation $record): string => match (true) {
                    $record->isFullyTranslated() => 'heroicon-s-check-circle',
                    $record->isPartiallyTranslated() => 'heroicon-s-exclamation-circle',
                    default => 'heroicon-s-x-circle',
                })
                ->color(fn (Translation $record): string => match (true) {
                    $record->isFullyTranslated() => 'success',
                    $record->isPartiallyTranslated() => 'warning',
                    default => 'danger',
                })
                ->tooltip(fn (Translation $record): string => match (true) {
                    $record->isFullyTranslated() => 'Fully Translated',
                    $record->isPartiallyTranslated() => 'Partial Translation',
                    default => 'Missing Translations',
                }),
            TextColumn::make('readable_label')
                ->label('Text')
                ->getStateUsing(fn (Translation $record) => $record->getReadableLabel())
                ->searchable(query: function (Builder $query, string $search): Builder {
                    return $query->where('key', 'like', "%{$search}%")
                        ->orWhere('text', 'like', "%{$search}%");
                })
                ->sortable(query: function (Builder $query, string $direction): Builder {
                    return $query->orderBy('key', $direction);
                })
                ->description(fn (Translation $record) => $record->scope === 'system'
                    ? "🔧 {$record->key}"
                    : ($record->key_group ? $record->key_group : null))
                ->wrap()
                ->tooltip(fn (Translation $record) => $record->key),
        ];

        foreach ($languages as $language) {
            $columns[] = TextInputColumn::make("lang_{$language->code}")
                ->label(strtoupper($language->code))
                ->getStateUsing(fn (Translation $record) => $record->getTranslation($language->code))
                ->updateStateUsing(function (Translation $record, $state) use ($language) {
                    $record->setTranslation($language->code, $state ?? '')->save();
                    Cache::forget('translation_stats');
                })
                ->extraAttributes(['style' => 'min-width: 200px']);
        }

        return $table
            ->columns($columns)
            ->groups([
                Group::make('key_group')
                    ->label('Group')
                    ->collapsible(),
            ])
            ->defaultGroup('key_group')
            ->filters([
                SelectFilter::make('scope')
                    ->label('View')
                    ->options([
                        'user'   => '🌐 User-facing translations',
                        'system' => '🔧 System / Developer keys',
                        'all'    => '📋 All translations',
                    ])
                    ->default('user')
                    ->query(function (Builder $query, array $data) {
                        $scope = $data['value'] ?? 'user';
                        if ($scope !== 'all') {
                            $query->where('scope', $scope);
                        }
                    }),
                SelectFilter::make('key_group')
                    ->label('Group')
                    ->options(fn () => Translation::query()->pluck('key_group', 'key_group')->unique()->filter()->toArray()),
                SelectFilter::make('translation_status')
                    ->label('Status')
                    ->options([
                        'missing'  => 'Missing translations',
                        'partial'  => 'Partial translations',
                        'complete' => 'Fully translated',
                    ])
                    ->query(function (Builder $query, array $data) {
                        $status = $data['value'] ?? null;
                        if (!$status) {
                            return;
                        }

                        $activeCodes = Language::where('is_active', true)->pluck('code')->toArray();

                        $query->where(function ($q) use ($status, $activeCodes) {
                            foreach ($activeCodes as $code) {
                                $jsonPath = "$.{$code}";
                                match ($status) {
                                    'missing'  => $q->where(function ($sq) use ($jsonPath) {
                                        $sq->whereNull("text->{$jsonPath}")
                                           ->orWhere("text->{$jsonPath}", '');
                                    }),
                                    'complete' => $q->where("text->{$jsonPath}", '!=', '')->whereNotNull("text->{$jsonPath}"),
                                    'partial'  => $q, // handled below
                                };
                            }

                            // Partial: at least one filled AND at least one empty
                            if ($status === 'partial') {
                                $q->where(function ($pq) use ($activeCodes) {
                                    $hasAny = false;
                                    foreach ($activeCodes as $code) {
                                        $jsonPath = "$.{$code}";
                                        $pq->orWhere(function ($inner) use ($jsonPath) {
                                            $inner->whereNull("text->{$jsonPath}")
                                                  ->orWhere("text->{$jsonPath}", '');
                                        });
                                    }
                                });
                                // Also must have at least one non-empty
                                $q->where(function ($pq) use ($activeCodes) {
                                    foreach ($activeCodes as $code) {
                                        $jsonPath = "$.{$code}";
                                        $pq->orWhere(function ($inner) use ($jsonPath) {
                                            $inner->where("text->{$jsonPath}", '!=', '')
                                                  ->whereNotNull("text->{$jsonPath}");
                                        });
                                    }
                                });
                            }
                        });
                    }),
            ])
            ->headerActions([
                // ── AI Batch Translate (Queued) ─────────────────
                Action::make('ai_batch_translate')
                    ->label('AI Batch Translate (Queued)')
                    ->icon('heroicon-o-sparkles')
                    ->color('warning')
                    ->requiresConfirmation()
                    ->modalHeading('AI Batch Translate')
                    ->modalDescription('Translate missing keys in batches using a queued job. Progress is tracked live.')
                    ->form([
                        Select::make('languages')
                            ->label('Target Languages')
                            ->options(fn () => Language::where('is_active', true)
                                ->where('is_default', false)
                                ->pluck('name', 'code')
                                ->toArray())
                            ->multiple()
                            ->searchable()
                            ->required(),
                    ])
                    ->action(function (array $data) {
                        $localeCodes = $data['languages'] ?? [];

                        foreach ($localeCodes as $code) {
                            $language = Language::where('code', $code)->first();
                            if (!$language) {
                                continue;
                            }

                            dispatch(new BatchTranslateMissingKeys(
                                localeCode: $language->code,
                                languageName: $language->name,
                                chunkSize: 15,
                                delaySeconds: 1,
                            ));
                        }

                        Notification::make()
                            ->title('Batch translation queued for ' . count($localeCodes) . ' language(s)')
                            ->body('Check the progress widget for live updates.')
                            ->success()
                            ->send();
                    }),

                // ── Sync with Codebase ──────────────────────────
                Action::make('scan_codebase')
                    ->label('Sync with Codebase')
                    ->icon('heroicon-o-magnifying-glass')
                    ->color('primary')
                    ->requiresConfirmation()
                    ->modalHeading('Sync Translations')
                    ->modalDescription('Choose how you want to sync the database with your codebase.')
                    ->form([
                        \Filament\Forms\Components\Toggle::make('clean')
                            ->label('Clean Database First')
                            ->helperText('Warning: This will delete ALL existing translations before scanning.')
                            ->default(false),
                        \Filament\Forms\Components\Toggle::make('merge_lang_files')
                            ->label('Merge lang/*.json (DB wins)')
                            ->helperText('Pull values from lang JSON files only when DB is empty.')
                            ->default(true),
                        \Filament\Forms\Components\Toggle::make('auto_translate')
                            ->label('Auto-Translate (AI)')
                            ->helperText('Automatically translate new keys using OpenAI.')
                            ->default(true),
                    ])
                    ->action(function (array $data, TranslationScannerService $service) {
                        $count = $service->scanAndSync(
                            clean: $data['clean'],
                            autoTranslate: $data['auto_translate'],
                            mergeLangFiles: $data['merge_lang_files'] ?? true
                        );

                        Cache::forget('translation_stats');

                        Notification::make()
                            ->title($count > 0 ? "Synced {$count} new keys!" : 'Codebase is in sync.')
                            ->success()
                            ->send();
                    }),

                // ── Publish to Files ────────────────────────────
                Action::make('publish_files')
                    ->label('Publish to Files')
                    ->icon('heroicon-o-cloud-arrow-up')
                    ->color('success')
                    ->requiresConfirmation()
                    ->modalHeading('Publish Translations')
                    ->modalDescription('This will write all translations from the database to your lang/*.json files. Existing files will be overwritten.')
                    ->action(function (TranslationFileService $service) {
                        $count = $service->publish();

                        Notification::make()
                            ->title("Successfully published {$count} language files!")
                            ->success()
                            ->send();
                    }),

                // ── Reset Rate Limit ────────────────────────────
                Action::make('reset_rate_limit')
                    ->label('Reset API Cooldown')
                    ->icon('heroicon-o-arrow-path')
                    ->color('gray')
                    ->requiresConfirmation()
                    ->modalDescription('Clear the OpenAI rate-limit cooldown so translations can resume immediately.')
                    ->visible(fn () => app(TranslationAiService::class)->isRateLimited())
                    ->action(function () {
                        app(TranslationAiService::class)->resetRateLimit();

                        Notification::make()
                            ->title('API cooldown cleared')
                            ->success()
                            ->send();
                    }),
            ])
            ->recordActions([])
            ->bulkActions([
                BulkActionGroup::make([
                    BulkAction::make('ai_auto_translate')
                        ->label('AI Auto-Translate')
                        ->icon('heroicon-m-sparkles')
                        ->color('success')
                        ->requiresConfirmation()
                        ->action(function (Collection $records, TranslationAiService $aiService) use ($languages) {
                            $defaultLang = $languages->where('is_default', true)->first();
                            $nonDefaultLanguages = $languages->where('is_default', false);

                            // Build a batch payload for all selected keys at once
                            foreach ($nonDefaultLanguages as $lang) {
                                $payload = [];

                                foreach ($records as $record) {
                                    $existing = $record->getTranslation($lang->code);
                                    if (!empty($existing)) {
                                        continue;
                                    }

                                    $sourceText = $record->getTranslation($defaultLang->code ?? 'en');

                                    // Humanize technical keys
                                    if (empty($sourceText) || (!str_contains($sourceText, ' ') && (str_contains($sourceText, '.') || str_contains($sourceText, '_')))) {
                                        $sourceText = $aiService->guessFromKey($record->key, "Key: {$record->key}") ?? $record->key;
                                        $record->setTranslation($defaultLang->code ?? 'en', $sourceText)->save();
                                    }

                                    $payload[$record->key] = $sourceText;
                                }

                                if (empty($payload)) {
                                    continue;
                                }

                                // Use batch API call instead of individual calls
                                $translated = $aiService->translateBatch($payload, $lang->name, 'Bulk translate from workdesk');

                                foreach ($translated as $key => $value) {
                                    if (is_string($value) && $value !== '') {
                                        Translation::updateTranslationFor($key, $lang->code, $value);
                                    }
                                }

                                if ($aiService->isRateLimited()) {
                                    Notification::make()
                                        ->title('Rate limited — some languages may not be translated yet')
                                        ->warning()
                                        ->send();
                                    break;
                                }
                            }

                            Cache::forget('translation_stats');

                            Notification::make()
                                ->title('AI Translation Complete!')
                                ->success()
                                ->send();
                        }),
                    DeleteBulkAction::make(),
                ]),
            ]);
    }

    public static function getWidgets(): array
    {
        return [
            // Add translation progress widget if needed
            // \AbaAbdellah\TranslationManager\Filament\Widgets\TranslationProgressWidget::class,
        ];
    }

    public static function getHeaderWidgets(): array
    {
        return [
            // Add header widgets if needed
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageTranslations::route('/'),
        ];
    }

    /**
     * Get header scan action for easy codebase scanning
     * Simple users can click "Scan Codebase" button instead of running artisan commands
     */
    public static function getHeaderScanAction(): array
    {
        return [
            Action::make('scan_codebase')
                ->label('Scan Codebase')
                ->icon('heroicon-o-magnifying-glass')
                ->color('primary')
                ->requiresConfirmation()
                ->modalHeading('Scan for Translation Keys')
                ->modalDescription('Automatically find all translation keys in your Vue, Blade, and PHP files.')
                ->form([
                    \Filament\Forms\Components\Toggle::make('auto_translate')
                        ->label('Auto-Translate New Keys (AI)')
                        ->helperText('Automatically translate newly discovered keys using OpenAI.')
                        ->default(false),
                ])
                ->action(function (array $data) {
                    $service = app(TranslationScannerService::class);
                    $count = $service->scanAndSync(
                        clean: false,
                        autoTranslate: $data['auto_translate'] ?? false,
                        mergeLangFiles: true
                    );

                    Cache::forget('translation_stats');

                    Notification::make()
                        ->title($count > 0 ? "Found {$count} new translation keys!" : 'No new keys found.')
                        ->body($count > 0 ? 'Go to Translations to view and translate them.' : 'Your codebase is in sync.')
                        ->success()
                        ->send();
                }),
        ];
    }
}
