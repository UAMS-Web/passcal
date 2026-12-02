<?php

declare(strict_types=1);

namespace App\Filament\Resources\EventSuggestions\Pages;

use App\Filament\Resources\EventSuggestions\EventSuggestionResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditEventSuggestion extends EditRecord
{
    protected static string $resource = EventSuggestionResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make(),
        ];
    }
}
