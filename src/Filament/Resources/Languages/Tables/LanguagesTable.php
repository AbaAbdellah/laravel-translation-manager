<?php

namespace AbaAbdellah\TranslationManager\Filament\Resources\Languages\Tables;

use AbaAbdellah\TranslationManager\Models\Language;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Table;
use Illuminate\Support\Facades\Gate;

class LanguagesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')
                    ->searchable()
                    ->sortable()
                    ->description(fn ($record) => $record->code),
                TextColumn::make('flag')
                    ->label(__('Flag'))
                    ->formatStateUsing(fn (string $state): string => strtoupper($state)),
                ToggleColumn::make('is_active')
                    ->label(__('Active'))
                    ->disabled(fn (Language $record) => $record->is_default || Gate::denies('translation-manager.edit'))
                    ->updateStateUsing(function (Language $record, $state) {
                        Gate::authorize('translation-manager.edit');
                        abort_if($record->is_default, 422);

                        $record->getConnection()->transaction(function () use ($record, $state) {
                            $current = Language::lockForUpdate()->findOrFail($record->getKey());
                            abort_if($current->is_default, 422);
                            $current->update(['is_active' => (bool) $state]);
                        });
                        $record->refresh();

                        return $record->is_active;
                    }),
                ToggleColumn::make('is_default')
                    ->label(__('Default'))
                    ->disabled(fn (Language $record) => $record->is_default || ! $record->is_active || Gate::denies('translation-manager.edit'))
                    ->updateStateUsing(function (Language $record, $state) {
                        Gate::authorize('translation-manager.edit');
                        abort_unless($state && $record->is_active, 422);

                        $record->getConnection()->transaction(function () use ($record) {
                            $languages = Language::orderBy('id')->lockForUpdate()->get();
                            $current = $languages->find($record->getKey());
                            abort_unless($current?->is_active, 422);
                            Language::where('is_default', true)->whereKeyNot($current->getKey())->update(['is_default' => false]);
                            $current->update(['is_default' => true]);
                            $record->refresh();
                        });

                        return $record->is_default;
                    }),
            ])
            ->filters([
                //
            ])
            ->defaultSort('name')
            ->recordAction(null) // No row click action
            ->recordUrl(null); // No edit page
    }
}
