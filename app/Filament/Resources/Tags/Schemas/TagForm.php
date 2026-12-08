<?php

declare(strict_types=1);

namespace App\Filament\Resources\Tags\Schemas;

use App\Filament\Support\GroupScope;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Schema;
use Illuminate\Contracts\Database\Eloquent\Builder;

class TagForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('title')
                    ->required(),
                // A tag with no group is global: only an administrator or curator may create one.
                // The form is only rendered for a signed-in user, so the null-safe call cannot see a guest.
                // @pest-mutate-ignore: RemoveNullSafeOperator
                Select::make('group_id')
                    ->relationship('group', 'name', fn (Builder $query): Builder => GroupScope::limitGroups($query))
                    ->rule(fn (): mixed => GroupScope::groupRule())
                    ->required(fn (): bool => auth()->user()?->writableGroupIds() !== null),
                Toggle::make('is_starred')
                    ->required(),
                TextInput::make('lw_id')
                    ->numeric(),
            ]);
    }
}
