<?php

declare(strict_types=1);

namespace App\Filament\Resources\Tags\Schemas;

use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Schema;

class TagForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('title')
                    ->required(),
                Select::make('group_id')
                    ->relationship('group', 'name'),
                Toggle::make('is_starred')
                    ->required(),
                TextInput::make('lw_id')
                    ->numeric(),
            ]);
    }
}
