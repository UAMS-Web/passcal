<?php

declare(strict_types=1);

namespace App\Filament\Resources\LinkedCalendars\Pages;

use App\Filament\Resources\LinkedCalendars\LinkedCalendarResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditLinkedCalendar extends EditRecord
{
    protected static string $resource = LinkedCalendarResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make(),
        ];
    }
}
