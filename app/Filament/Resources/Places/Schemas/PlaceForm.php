<?php

declare(strict_types=1);

namespace App\Filament\Resources\Places\Schemas;

use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Schema;

class PlaceForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('title')
                    ->required(),
                TextInput::make('latitude')
                    ->numeric(),
                TextInput::make('longitude')
                    ->numeric(),
                Toggle::make('is_preset')
                    ->required(),
                Toggle::make('requires_reservation')
                    ->required(),
                TextInput::make('reservation_instructions'),
                TextInput::make('lw_id')
                    ->numeric(),
            ]);
    }
}
