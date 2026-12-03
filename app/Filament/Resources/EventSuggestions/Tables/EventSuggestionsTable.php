<?php

declare(strict_types=1);

namespace App\Filament\Resources\EventSuggestions\Tables;

use App\Models\EventSuggestion;
use App\Services\Sharing\SharingService;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class EventSuggestionsTable
{
    public static function configure(Table $table): Table
    {
        $can = fn (EventSuggestion $record): bool => $record->status === 'pending'
            && auth()->user()?->can('publish', $record->event->replicate()->forceFill(['group_id' => $record->to_group_id]));

        return $table
            ->columns([
                TextColumn::make('event.title')->label('Event')->searchable()->limit(45),
                TextColumn::make('event.group.name')->label('From'),
                TextColumn::make('toGroup.name')->label('Suggested to'),
                TextColumn::make('suggestedBy.name')->label('By'),
                TextColumn::make('status')->badge()->color(fn (string $state): string => match ($state) {
                    'pending' => 'warning',
                    'declined' => 'gray',
                    default => 'success',
                }),
                TextColumn::make('created_at')->dateTime('M j, Y')->sortable(),
            ])
            ->defaultSort('created_at', 'desc')
            ->filters([
                SelectFilter::make('status')->options([
                    'pending' => 'Pending', 'accepted_linked' => 'Accepted (linked)',
                    'accepted_copy' => 'Accepted (copy)', 'declined' => 'Declined',
                ]),
            ])
            ->recordActions([
                Action::make('acceptLinked')
                    ->label('Accept as linked')
                    ->icon('heroicon-o-link')
                    ->visible($can)
                    ->tooltip('Stays in sync with the original event')
                    ->action(function (EventSuggestion $record): void {
                        app(SharingService::class)->accept($record, linked: true);
                        Notification::make()->success()->title('Accepted as linked copy')->send();
                    }),
                Action::make('acceptCopy')
                    ->label('Accept as copy')
                    ->icon('heroicon-o-document-duplicate')
                    ->visible($can)
                    ->tooltip('Independent copy you can edit freely')
                    ->action(function (EventSuggestion $record): void {
                        app(SharingService::class)->accept($record, linked: false);
                        Notification::make()->success()->title('Copied — find it in Events as pending')->send();
                    }),
                Action::make('decline')
                    ->label('Decline')
                    ->icon('heroicon-o-x-circle')
                    ->color('danger')
                    ->visible($can)
                    ->action(fn (EventSuggestion $record) => app(SharingService::class)->decline($record)),
            ]);
    }
}
