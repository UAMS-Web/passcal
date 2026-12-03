<?php

declare(strict_types=1);

namespace App\Filament\Resources\Groups\Schemas;

use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Schema;

class GroupForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('name')
                    ->required(),
                TextInput::make('public_name'),
                TextInput::make('slug')
                    ->required(),
                TextInput::make('timezone')
                    ->required()
                    ->default('America/Chicago'),
                Toggle::make('is_excluded')
                    ->required(),
                TextInput::make('lw_id')
                    ->numeric(),
            ]);
    }
}
