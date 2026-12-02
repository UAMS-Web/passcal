<?php

declare(strict_types=1);

namespace App\Filament\Resources\LinkedCalendars\Pages;

use App\Filament\Resources\LinkedCalendars\LinkedCalendarResource;
use Filament\Resources\Pages\CreateRecord;

class CreateLinkedCalendar extends CreateRecord
{
    protected static string $resource = LinkedCalendarResource::class;
}
