<?php

declare(strict_types=1);

namespace App\Filament\Resources\Registrations\Pages;

use App\Filament\Resources\Registrations\RegistrationResource;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Support\Str;

class CreateRegistration extends CreateRecord
{
    protected static string $resource = RegistrationResource::class;

    /**
     * A registration added by staff takes the status and headcount the form sets, so the event's capacity limits
     * do not apply to it. It still needs the token the public form issues, which is
     * what a registrant uses to cancel.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $data['cancel_token'] = Str::random(40);

        return $data;
    }
}
