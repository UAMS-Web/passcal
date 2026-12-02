<?php

namespace App\Filament\Resources\EventSuggestions\Pages;

use App\Filament\Resources\EventSuggestions\EventSuggestionResource;
use Filament\Resources\Pages\CreateRecord;

class CreateEventSuggestion extends CreateRecord
{
    protected static string $resource = EventSuggestionResource::class;
}
