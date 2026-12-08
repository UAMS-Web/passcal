<?php

declare(strict_types=1);

namespace App\Filament\Resources\Events\Pages;

use App\Filament\Resources\Events\EventResource;
use App\Models\Event;
use App\Services\Accessibility\PublishGate;
use App\Services\Recurrence\InstanceMaterializer;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;

class CreateEvent extends CreateRecord
{
    protected static string $resource = EventResource::class;

    protected function afterCreate(): void
    {
        /** @var Event $record the event resource's record */
        $record = ($this->record ?? throw new \LogicException('A created event has a record.'))->refresh();
        app(InstanceMaterializer::class)->materialize($record);

        $result = app(PublishGate::class)->evaluate($record);
        if (! $result->passed()) {
            if ($record->status === 'published') {
                $record->forceFill(['status' => 'pending'])->save();
            }

            Notification::make()
                ->danger()
                ->title('Saved, but not published: fix these accessibility issues')
                ->body(implode("\n\n", array_column($result->failures, 'message')))
                ->persistent()
                ->send();
        }
    }
}
