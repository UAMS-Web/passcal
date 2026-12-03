<?php

declare(strict_types=1);

namespace App\Filament\Resources\EventSuggestions;

use App\Filament\Resources\EventSuggestions\Pages\CreateEventSuggestion;
use App\Filament\Resources\EventSuggestions\Pages\EditEventSuggestion;
use App\Filament\Resources\EventSuggestions\Pages\ListEventSuggestions;
use App\Filament\Resources\EventSuggestions\Schemas\EventSuggestionForm;
use App\Filament\Resources\EventSuggestions\Tables\EventSuggestionsTable;
use App\Models\EventSuggestion;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;

class EventSuggestionResource extends Resource
{
    protected static ?string $model = EventSuggestion::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedRectangleStack;

    public static function form(Schema $schema): Schema
    {
        return EventSuggestionForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return EventSuggestionsTable::configure($table);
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
            'index' => ListEventSuggestions::route('/'),
            'create' => CreateEventSuggestion::route('/create'),
            'edit' => EditEventSuggestion::route('/{record}/edit'),
        ];
    }
}
