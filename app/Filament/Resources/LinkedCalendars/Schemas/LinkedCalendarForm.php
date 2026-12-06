<?php

declare(strict_types=1);

// cspell:ignore passcal

namespace App\Filament\Resources\LinkedCalendars\Schemas;

use App\Models\LinkedCalendar;
use Filament\Forms\Components\KeyValue;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

/**
 * Linked calendar configuration (PLAN §4d). Each row feeds the hourly
 * `passcal:sync-calendars` job: events are pulled from the external source,
 * run through the a11y gate, and published or queued. `sync_state` (delta
 * tokens / content hashes) and `last_refreshed_at` are owned by the sync
 * engine and are not edited here.
 */
class LinkedCalendarForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Source')
                    ->schema([
                        Select::make('group_id')
                            ->relationship('group', 'name')
                            ->label('Owned by group')
                            ->searchable()
                            ->preload()
                            ->required()
                            ->helperText('Synced events are created in this group.'),
                        TextInput::make('title')
                            ->required()
                            ->helperText('Internal label for this feed.'),
                        Select::make('provider')
                            ->options([
                                'ics' => 'ICS / iCal URL',
                                'microsoft_graph' => 'Microsoft 365 (Outlook)',
                            ])
                            ->default('ics')
                            ->required(),
                        TextInput::make('url')
                            ->label('Feed URL')
                            ->url()
                            ->maxLength(500)
                            ->requiredIf('provider', 'ics')
                            ->helperText('Public ICS/iCal URL. Leave blank for Microsoft 365 calendars (resolved via Graph).'),
                        Toggle::make('is_active')
                            ->default(true)
                            ->helperText('Inactive feeds are skipped by the hourly sync.'),
                    ]),
                Section::make('Defaults for synced events')
                    ->description('Applied to every event created from this feed. Common keys: visibility (public/internal), type, image.')
                    ->schema([
                        KeyValue::make('defaults')
                            ->label('Defaults')
                            ->keyLabel('Setting')
                            ->valueLabel('Value')
                            ->addActionLabel('Add default'),
                    ]),
                Section::make('Sync status')
                    ->schema([
                        Placeholder::make('last_refreshed_at')
                            ->label('Last refreshed')
                            ->content(fn (LinkedCalendar $record) => $record->last_refreshed_at?->diffForHumans() ?? 'Never'),
                    ])
                    ->hiddenOn('create'),
            ]);
    }
}
