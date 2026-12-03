<?php

declare(strict_types=1);

namespace App\Filament\Resources\LinkedCalendars\Pages;

use App\Filament\Resources\LinkedCalendars\LinkedCalendarResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListLinkedCalendars extends ListRecords
{
    protected static string $resource = LinkedCalendarResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}
