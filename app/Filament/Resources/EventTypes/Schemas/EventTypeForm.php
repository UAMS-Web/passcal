<?php

declare(strict_types=1);

namespace App\Filament\Resources\EventTypes\Schemas;

use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Schema;

class EventTypeForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('dimension')
                    ->required()
                    ->default('type'),
                TextInput::make('title')
                    ->required(),
                Toggle::make('is_starred')
                    ->required(),
                TextInput::make('lw_id')
                    ->numeric(),
            ]);
    }
}
