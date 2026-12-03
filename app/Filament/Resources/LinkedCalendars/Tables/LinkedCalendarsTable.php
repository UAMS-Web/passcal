<?php

declare(strict_types=1);

namespace App\Filament\Resources\LinkedCalendars\Tables;

use App\Models\LinkedCalendar;
use App\Services\Sync\CalendarSync;
use Filament\Actions\Action;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;

class LinkedCalendarsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('group.name')
                    ->label('Group')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('title')
                    ->searchable(),
                TextColumn::make('provider')
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => match ($state) {
                        'microsoft_graph' => 'Microsoft 365',
                        'ics' => 'ICS',
                        default => $state,
                    })
                    ->color(fn (string $state): string => $state === 'microsoft_graph' ? 'info' : 'gray'),
                IconColumn::make('is_active')
                    ->label('Active')
                    ->boolean(),
                TextColumn::make('last_refreshed_at')
                    ->label('Last refreshed')
                    ->dateTime()
                    ->sortable()
                    ->placeholder('Never'),
            ])
            ->filters([
                SelectFilter::make('group')
                    ->relationship('group', 'name')
                    ->searchable()
                    ->preload(),
                SelectFilter::make('provider')
                    ->options([
                        'ics' => 'ICS',
                        'microsoft_graph' => 'Microsoft 365',
                    ]),
                TernaryFilter::make('is_active')
                    ->label('Active'),
            ])
            ->recordActions([
                Action::make('sync')
                    ->label('Sync now')
                    ->icon('heroicon-o-arrow-path')
                    ->requiresConfirmation()
                    ->modalDescription('Pull events from this feed now. Synced events still pass through the accessibility gate before publishing.')
                    ->action(function (LinkedCalendar $record): void {
                        try {
                            $stats = app(CalendarSync::class)->sync($record);
                            Notification::make()
                                ->title('Sync complete')
                                ->body("{$stats['synced']} synced — {$stats['published']} published, {$stats['queued']} in a11y queue, {$stats['removed']} removed.")
                                ->success()
                                ->send();
                        } catch (\Throwable $throwable) {
                            Notification::make()
                                ->title('Sync failed')
                                ->body($throwable->getMessage())
                                ->danger()
                                ->send();
                        }
                    }),
                EditAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ]);
    }
}
