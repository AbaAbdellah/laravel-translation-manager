<?php

namespace AbaAbdellah\TranslationManager\Filament\Resources\Languages\Tables;

use Filament\Notifications\Notification;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Table;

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
                    ->afterStateUpdated(function ($record, $state) {
                        if ($state) {
                            Notification::make()
                                ->success()
                                ->title('Language activated!')
                                ->body("Auto-translation job queued for {$record->name}. Run: php artisan queue:work")
                                ->persistent()
                                ->send();
                        }
                    }),
                ToggleColumn::make('is_default')
                    ->label('Default')
                    ->disabled(fn ($record) => $record->is_default), // Can't disable default
            ])
            ->filters([
                //
            ])
            ->defaultSort('name')
            ->recordAction(null) // No row click action
            ->recordUrl(null); // No edit page
    }
}
