<?php

declare(strict_types=1);

namespace App\Filament\Resources\Events\Pages;

use App\Filament\Resources\Events\EventResource;
use App\Models\Event;
use App\Services\Accessibility\PublishGate;
use App\Services\Recurrence\InstanceMaterializer;
use Filament\Actions\DeleteAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;

class EditEvent extends EditRecord
{
    protected static string $resource = EventResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make(),
        ];
    }

    /**
     * Every save re-runs the accessibility gate (D4). A published event edited
     * into a failing state is pulled back to pending — editing ends the
     * imported-legacy bypass.
     */
    protected function afterSave(): void
    {
        /** @var Event $record the event resource's record */
        $record = $this->getRecord()->refresh();
        app(InstanceMaterializer::class)->materialize($record);
        $result = app(PublishGate::class)->evaluate($record);

        if (! $result->passed()) {
            if ($record->status === 'published') {
                $record->forceFill(['status' => 'pending'])->save();
            }

            Notification::make()
                ->danger()
                ->title($record->wasChanged('status') ? 'Unpublished: fix these accessibility issues' : 'Accessibility issues to fix before publishing')
                ->body(implode("\n\n", array_column($result->failures, 'message')))
                ->persistent()
                ->send();
        }
    }
}
