<?php

declare(strict_types=1);

namespace App\Filament\Resources\Registrations\Schemas;

use App\Filament\Support\GroupScope;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Schema;
use Illuminate\Contracts\Database\Eloquent\Builder;

class RegistrationForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Select::make('event_id')
                    ->relationship('event', 'title', fn (Builder $query): Builder => GroupScope::limitEvents($query))
                    ->rule(fn (): mixed => GroupScope::eventRule())
                    ->required(),
                TextInput::make('event_instance_id')
                    ->numeric(),
                TextInput::make('firstname')
                    ->required(),
                TextInput::make('lastname')
                    ->required(),
                TextInput::make('email')
                    ->label('Email address')
                    ->email()
                    ->required(),
                TextInput::make('phone')
                    ->tel(),
                TextInput::make('attending')
                    ->required()
                    ->numeric()
                    ->default(1),
                TextInput::make('comments'),
                TextInput::make('status')
                    ->required()
                    ->default('confirmed'),
            ]);
    }
}
