<?php

declare(strict_types=1);

namespace App\Filament\Resources\Events\Tables;

use App\Models\Event;
use App\Models\Group;
use App\Services\Accessibility\PublishGate;
use App\Services\Sharing\SharingService;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class EventsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('title')->searchable()->limit(45),
                TextColumn::make('group.name')->label('Group')->sortable(),
                TextColumn::make('starts_at')->dateTime('M j, Y g:ia')->sortable(),
                TextColumn::make('recurrence')->badge()->color(fn (string $state): string => $state === 'none' ? 'gray' : 'info'),
                TextColumn::make('status')->badge()->color(fn (string $state): string => match ($state) {
                    'published' => 'success',
                    'pending' => 'warning',
                    default => 'gray',
                }),
                TextColumn::make('a11y_status')->label('A11y')->badge()->color(fn (string $state): string => match ($state) {
                    'passed' => 'success',
                    'failed' => 'danger',
                    'legacy' => 'warning',
                    default => 'gray',
                }),
                IconColumn::make('is_starred')->boolean()->label('★')->toggleable(),
            ])
            ->defaultSort('starts_at', 'desc')
            ->filters([
                SelectFilter::make('group')->relationship('group', 'name'),
                SelectFilter::make('status')->options([
                    'published' => 'Published', 'pending' => 'Pending', 'hidden' => 'Hidden', 'draft' => 'Draft',
                ]),
                SelectFilter::make('a11y_status')->label('A11y status')->options([
                    'passed' => 'Passed', 'failed' => 'Failed', 'legacy' => 'Legacy (imported)', 'unchecked' => 'Unchecked',
                ]),
            ])
            ->recordActions([
                // The hard accessibility block (D4): publishing routes through the
                // gate; failures surface as actionable messages, no override exists.
                Action::make('publish')
                    ->label('Publish')
                    ->icon('heroicon-o-check-circle')
                    ->visible(fn (Event $record): bool => $record->status !== 'published'
                        && auth()->user()?->can('publish', $record))
                    ->action(function (Event $record): void {
                        $result = app(PublishGate::class)->publish($record);
                        if ($result->passed()) {
                            Notification::make()->success()->title('Event published')->send();
                        } else {
                            Notification::make()
                                ->danger()
                                ->title('Publishing blocked: fix these accessibility issues')
                                ->body(implode("\n\n", array_column($result->failures, 'message')))
                                ->persistent()
                                ->send();
                        }
                    }),
                Action::make('suggest')
                    ->label('Suggest to group')
                    ->icon('heroicon-o-share')
                    ->schema([
                        Select::make('group_id')
                            ->label('Suggest to')
                            ->options(fn (Event $record) => Group::where('id', '!=', $record->group_id)
                                ->orderBy('name')->pluck('name', 'id'))
                            ->searchable()
                            ->required(),
                    ])
                    ->action(function (Event $record, array $data): void {
                        app(SharingService::class)->suggest(
                            $record,
                            Group::query()->whereKey($data['group_id'])->firstOrFail(),
                            auth()->user(),
                        );
                        Notification::make()->success()->title('Suggestion sent')->send();
                    }),
                Action::make('recheck')
                    ->label('Re-check a11y')
                    ->icon('heroicon-o-shield-check')
                    ->visible(fn (Event $record): bool => $record->status === 'published')
                    ->action(function (Event $record): void {
                        $result = app(PublishGate::class)->publish($record);
                        Notification::make()
                            ->{$result->passed() ? 'success' : 'danger'}()
                            ->title($result->passed() ? 'Accessibility checks pass' : 'Unpublished: accessibility issues found')
                            ->body(implode("\n\n", array_column($result->failures, 'message')))
                            ->send();
                    }),
                EditAction::make(),
            ]);
    }
}
