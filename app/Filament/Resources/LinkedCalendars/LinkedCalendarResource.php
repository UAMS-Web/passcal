<?php

declare(strict_types=1);

namespace App\Filament\Resources\LinkedCalendars;

use App\Filament\Resources\LinkedCalendars\Pages\CreateLinkedCalendar;
use App\Filament\Resources\LinkedCalendars\Pages\EditLinkedCalendar;
use App\Filament\Resources\LinkedCalendars\Pages\ListLinkedCalendars;
use App\Filament\Resources\LinkedCalendars\Schemas\LinkedCalendarForm;
use App\Filament\Resources\LinkedCalendars\Tables\LinkedCalendarsTable;
use App\Models\LinkedCalendar;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;

class LinkedCalendarResource extends Resource
{
    protected static ?string $model = LinkedCalendar::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCalendarDateRange;

    protected static ?string $recordTitleAttribute = 'title';

    protected static ?string $navigationLabel = 'Linked calendars';

    public static function form(Schema $schema): Schema
    {
        return LinkedCalendarForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return LinkedCalendarsTable::configure($table);
    }

    public static function getRelations(): array
    {
        return [
            //
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListLinkedCalendars::route('/'),
            'create' => CreateLinkedCalendar::route('/create'),
            'edit' => EditLinkedCalendar::route('/{record}/edit'),
        ];
    }
}
