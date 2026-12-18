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
                    ->label('Flag')
                    ->formatStateUsing(fn (string $state): string => strtoupper($state)),
                ToggleColumn::make('is_active')
                    ->label('Active')
                    ->disabled(fn (Language $record) => $record->is_default || Gate::denies('translation-manager.edit'))
                    ->updateStateUsing(function (Language $record, $state) {
                        Gate::authorize('translation-manager.edit');
                        abort_if($record->is_default, 422);

                        $record->update(['is_active' => (bool) $state]);

                        return $record->is_active;
                    }),
                ToggleColumn::make('is_default')
                    ->label('Default')
                    ->disabled(fn (Language $record) => $record->is_default || ! $record->is_active || Gate::denies('translation-manager.edit'))
                    ->updateStateUsing(function (Language $record, $state) {
                        Gate::authorize('translation-manager.edit');
                        abort_unless($state && $record->is_active, 422);

                        $record->getConnection()->transaction(function () use ($record) {
                            Language::where('is_default', true)->whereKeyNot($record->getKey())->update(['is_default' => false]);
                            $record->update(['is_default' => true]);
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
