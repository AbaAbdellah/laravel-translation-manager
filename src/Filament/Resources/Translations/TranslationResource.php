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
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\TextInputColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Grouping\Group;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Gate;

class TranslationResource extends Resource
{
    protected static ?string $model = Translation::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::Language;

    public static function canViewAny(): bool
    {
        return Gate::allows('translation-manager.view') && parent::canViewAny();
    }

    public static function getNavigationSort(): ?int
    {
        return (int) config('translation-manager.filament.navigation_sort', 2);
    }

    public static function getNavigationGroup(): ?string
    {
        return config('translation-manager.filament.navigation_group');
    }

    public static function getEloquentQuery(): Builder
    {
        // With JSON column: one row per key, no language filtering needed.
        // Scope filtering is handled by the table filter (defaults to 'user').
        return parent::getEloquentQuery();
    }

    public static function getModelLabel(): string
    {
        return __('Translation Workdesk');
    }

    public static function table(Table $table): Table
    {
        $languages = Language::where('is_active', true)->get();

        $codes = $languages->pluck('code');
        $columns = [
            IconColumn::make('status')
                ->label(__('Status'))
                ->getStateUsing(function (Translation $record) use ($codes) {
                    $filled = $codes->filter(fn ($code) => $record->getTranslation($code) !== '')->count();

                    return ! $filled ? 'missing' : ($filled === $codes->count() ? 'complete' : 'partial');
                })
                ->icon(fn (string $state) => match ($state) {
                    'complete' => 'heroicon-s-check-circle',
                    'partial' => 'heroicon-s-exclamation-circle',
                    default => 'heroicon-s-x-circle',
                })
                ->color(fn (string $state) => match ($state) {
                    'complete' => 'success',
                    'partial' => 'warning',
                    default => 'danger',
                })
                ->tooltip(fn (string $state) => __(ucfirst($state)))
                ->extraAttributes(fn (string $state) => ['aria-label' => __(ucfirst($state))]),
            TextColumn::make('readable_label')
                ->label(__('Text'))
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
                ->disabled(fn () => Gate::denies('translation-manager.edit'))
                ->updateStateUsing(function (Translation $record, $state) use ($language) {
                    Gate::authorize('translation-manager.edit');

                    $record->setTranslation($language->code, $state ?? '')->save();
                    Cache::forget(Translation::statsCacheKey());
                })
                ->extraAttributes(['style' => 'min-width: 200px']);
        }

        return $table
            ->columns($columns)
            ->groups([
                Group::make('key_group')
                    ->label(__('Group'))
                    ->collapsible(),
            ])
            ->defaultGroup('key_group')
            ->filters([
                SelectFilter::make('scope')
                    ->label(__('View'))
                    ->options([
                        'user' => '🌐 User-facing translations',
                        'system' => '🔧 System / Developer keys',
                        'all' => '📋 All translations',
                    ])
                    ->default('user')
                    ->query(function (Builder $query, array $data) {
                        $scope = $data['value'] ?? 'user';
                        if ($scope !== 'all') {
                            $query->where('scope', $scope);
                        }
                    }),
                SelectFilter::make('key_group')
                    ->label(__('Group'))
                    ->options(fn () => Translation::query()->distinct()->pluck('key_group', 'key_group')->unique()->filter()->toArray()),
                SelectFilter::make('translation_status')
                    ->label(__('Status'))
                    ->options([
                        'missing' => 'Missing translations',
                        'partial' => 'Partial translations',
                        'complete' => 'Fully translated',
                    ])
                    ->query(function (Builder $query, array $data) {
                        $status = $data['value'] ?? null;
                        if (! $status) {
                            return;
                        }

                        $activeCodes = Language::where('is_active', true)->pluck('code')->toArray();

                        $query->where(function ($q) use ($status, $activeCodes) {
                            foreach ($activeCodes as $code) {
                                $jsonPath = $code;
                                match ($status) {
                                    'missing' => $q->where(function ($sq) use ($jsonPath) {
                                        $sq->whereNull("text->{$jsonPath}")
                                            ->orWhere("text->{$jsonPath}", '');
                                    }),
                                    'complete' => $q->where("text->{$jsonPath}", '!=', '')->whereNotNull("text->{$jsonPath}"),
                                    'partial' => $q, // handled below
                                };
                            }

                            // Partial: at least one filled AND at least one empty
                            if ($status === 'partial') {
                                $q->where(function ($pq) use ($activeCodes) {
                                    foreach ($activeCodes as $code) {
                                        $jsonPath = $code;
                                        $pq->orWhere(function ($inner) use ($jsonPath) {
                                            $inner->whereNull("text->{$jsonPath}")
                                                ->orWhere("text->{$jsonPath}", '');
                                        });
                                    }
                                });
                                // Also must have at least one non-empty
                                $q->where(function ($pq) use ($activeCodes) {
                                    foreach ($activeCodes as $code) {
                                        $jsonPath = $code;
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
                    ->authorize('translation-manager.translate')
                    ->disabled(fn () => ! config('openai.api_key'))
                    ->label(__('AI Batch Translate (Queued)'))
                    ->icon('heroicon-o-sparkles')
                    ->color('warning')
                    ->requiresConfirmation()
                    ->modalHeading(__('AI Batch Translate'))
                    ->modalDescription(__('Send missing translations to OpenAI using the configured queue.'))
                    ->form([
                        Select::make('languages')
                            ->label(__('Target Languages'))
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
                            $language = Language::where('code', $code)->where('is_active', true)->where('is_default', false)->first();
                            if (! $language) {
                                continue;
                            }

                            dispatch(new BatchTranslateMissingKeys(
                                localeCode: $language->code,
                                languageName: $language->name,
                            ));
                        }

                        Notification::make()
                            ->title('Batch translation queued for '.count($localeCodes).' language(s)')
                            ->success()
                            ->send();
                    }),

                // ── Sync with Codebase ──────────────────────────
                Action::make('scan_codebase')
                    ->authorize('translation-manager.edit')
                    ->label(__('Sync with Codebase'))
                    ->icon('heroicon-o-magnifying-glass')
                    ->color('primary')
                    ->requiresConfirmation()
                    ->modalHeading(__('Sync Translations'))
                    ->modalDescription(__('Choose how you want to sync the database with your codebase.'))
                    ->form([
                        Toggle::make('clean')
                            ->visible(fn () => Gate::allows('translation-manager.delete'))
                            ->label(__('Clean Database First'))
                            ->helperText(__('Warning: This will delete ALL existing translations before scanning.'))
                            ->default(false),
                        Toggle::make('merge_lang_files')
                            ->label(__('Merge JSON and PHP files (DB wins)'))
                            ->helperText(__('Pull values from lang JSON files only when DB is empty.'))
                            ->default(true),
                        Toggle::make('auto_translate')
                            ->visible(fn () => Gate::allows('translation-manager.translate'))
                            ->disabled(fn () => ! config('openai.api_key'))
                            ->label(__('Auto-Translate (AI)'))
                            ->helperText(__('Queue all missing translations using OpenAI.'))
                            ->default(false),
                    ])
                    ->action(function (array $data, TranslationScannerService $service) {
                        $clean = (bool) ($data['clean'] ?? false);
                        $autoTranslate = (bool) ($data['auto_translate'] ?? false);
                        if ($clean) {
                            Gate::authorize('translation-manager.delete');
                        }
                        if ($autoTranslate) {
                            Gate::authorize('translation-manager.translate');
                        }

                        $count = $service->scanAndSync(
                            clean: $clean,
                            autoTranslate: $autoTranslate && ! $clean,
                            mergeLangFiles: $data['merge_lang_files'] ?? true
                        );

                        Cache::forget(Translation::statsCacheKey());

                        Notification::make()
                            ->title("Scan finished. {$count} new keys found in source.")
                            ->success()
                            ->send();
                    }),

                // ── Publish to Files ────────────────────────────
                Action::make('publish_files')
                    ->authorize('translation-manager.publish')
                    ->label(__('Publish to Files'))
                    ->icon('heroicon-o-cloud-arrow-up')
                    ->color('success')
                    ->requiresConfirmation()
                    ->modalHeading(__('Publish Translations'))
                    ->modalDescription(__('Merge database translations into your JSON files and back up existing files.'))
                    ->action(function (TranslationFileService $service) {
                        $count = $service->publish();

                        Notification::make()
                            ->title("Successfully published {$count} language files!")
                            ->success()
                            ->send();
                    }),

                // ── Reset Rate Limit ────────────────────────────
                Action::make('reset_rate_limit')
                    ->authorize('translation-manager.translate')
                    ->label(__('Reset API Cooldown'))
                    ->icon('heroicon-o-arrow-path')
                    ->color('gray')
                    ->requiresConfirmation()
                    ->modalDescription(__('Clear the OpenAI rate-limit cooldown so translations can resume immediately.'))
                    ->visible(fn () => app(TranslationAiService::class)->isRateLimited())
                    ->action(function () {
                        app(TranslationAiService::class)->resetRateLimit();

                        Notification::make()
                            ->title(__('API cooldown cleared'))
                            ->success()
                            ->send();
                    }),
            ])
            ->recordActions([])
            ->bulkActions([
                BulkActionGroup::make([
                    BulkAction::make('ai_auto_translate')
                        ->authorize(['translation-manager.edit', 'translation-manager.translate'])
                        ->disabled(fn () => ! config('openai.api_key'))
                        ->label(__('AI Auto-Translate'))
                        ->icon('heroicon-m-sparkles')
                        ->color('success')
                        ->requiresConfirmation()
                        ->action(function (Collection $records) use ($languages) {
                            $targets = $languages->where('is_default', false);
                            foreach ($targets as $lang) {
                                foreach ($records->pluck('id')->chunk(500) as $ids) {
                                    dispatch(new BatchTranslateMissingKeys(
                                        localeCode: $lang->code,
                                        languageName: $lang->name,
                                        recordIds: $ids->values()->all(),
                                    ));
                                }
                            }

                            Notification::make()
                                ->title(__('Selected translations queued for :count languages', ['count' => $targets->count()]))
                                ->success()
                                ->send();
                        }),
                    DeleteBulkAction::make()->authorize('translation-manager.delete'),
                ]),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageTranslations::route('/'),
        ];
    }
}
