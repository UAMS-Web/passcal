<?php

declare(strict_types=1);

// cspell:ignore firstname lastname waitlisted heroicon waitlist

namespace App\Filament\Resources\Registrations\Tables;

use App\Models\Registration;
use App\Services\Registration\RegistrationService;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Collection;

class RegistrationsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('event.title')->label('Event')->searchable()->limit(40),
                TextColumn::make('firstname')->label('First')->searchable(),
                TextColumn::make('lastname')->label('Last')->searchable(),
                TextColumn::make('email')->searchable(),
                TextColumn::make('attending')->numeric(),
                TextColumn::make('status')->badge()->color(fn (string $state): string => match ($state) {
                    'confirmed' => 'success',
                    'waitlisted' => 'warning',
                    'cancelled' => 'gray',
                    'attended' => 'info',
                    default => 'danger',
                }),
                TextColumn::make('created_at')->label('Registered')->dateTime('M j, Y g:ia')->sortable(),
            ])
            ->defaultSort('created_at', 'desc')
            ->filters([
                SelectFilter::make('event')->relationship('event', 'title'),
                SelectFilter::make('status')->options([
                    'confirmed' => 'Confirmed', 'waitlisted' => 'Waitlisted',
                    'cancelled' => 'Cancelled', 'attended' => 'Attended', 'no_show' => 'No-show',
                ]),
            ])
            ->headerActions([
                Action::make('export')
                    ->label('Export CSV')
                    ->icon('heroicon-o-arrow-down-tray')
                    ->action(function ($livewire) {
                        $rows = $livewire->getFilteredTableQuery()->with('event')->get();

                        return response()->streamDownload(function () use ($rows): void {
                            $out = fopen('php://output', 'w');
                            fputcsv($out, ['Event', 'First name', 'Last name', 'Email', 'Phone', 'Attending', 'Status', 'Comments', 'Registered at'], escape: '\\');
                            foreach ($rows as $r) {
                                fputcsv(
                                    $out,
                                    [
                                        $r->event->title, $r->firstname, $r->lastname, $r->email,
                                        $r->phone, $r->attending, $r->status, $r->comments, $r->created_at,
                                    ],
                                    escape: '\\'
                                );
                            }

                            // The stream closes with the callback anyway.
                            // @pest-mutate-ignore: RemoveFunctionCall
                            fclose($out);
                        }, 'registrations-'.now()->format('Y-m-d').'.csv');
                    }),
            ])
            ->recordActions([
                // Cancelling via the service triggers waitlist auto-promotion.
                Action::make('cancel')
                    ->label('Cancel')
                    ->icon('heroicon-o-x-circle')
                    ->color('danger')
                    ->requiresConfirmation()
                    ->visible(fn (Registration $record): bool => $record->status !== 'cancelled')
                    ->action(fn (Registration $record) => app(RegistrationService::class)->cancel($record)),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    BulkAction::make('markAttended')
                        ->label('Mark attended')
                        ->action(fn (Collection $records) => $records->each->update(['status' => 'attended'])),
                    BulkAction::make('markNoShow')
                        ->label('Mark no-show')
                        ->action(fn (Collection $records) => $records->each->update(['status' => 'no_show'])),
                ]),
            ]);
    }
}
