<?php

declare(strict_types=1);

// cspell:ignore lwcw livewhale

namespace App\Filament\Resources\Widgets\Schemas;

use App\Filament\Support\GroupScope;
use App\Models\Widget;
use Filament\Forms\Components\KeyValue;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Illuminate\Contracts\Database\Eloquent\Builder;
use Illuminate\Support\HtmlString;

/**
 * Widget builder (PLAN §2 tier 2). Saved settings live in `args`, the same
 * key/value vocabulary the LiveWhale import preserved (group, tag, max,
 * header, max_days, …) and the render endpoint consumes. The embed snippet is
 * the exact markup the uams-2020 WordPress block emits.
 */
class WidgetForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Widget')
                    ->schema([
                        TextInput::make('title')->required()
                            ->helperText('Internal name, shown in this list only.'),
                        Select::make('group_id')
                            ->relationship('group', 'name', fn (Builder $query): Builder => GroupScope::limitGroups($query))
                            ->rule(fn (): mixed => GroupScope::groupRule())
                            ->label('Owned by group')->searchable()->nullable(),
                    ]),
                Section::make('Event settings')
                    ->description('These map to the feed filters. Common keys: group, tag (pipe | separates alternatives), category, audience, max, max_days, header, only_starred, start_date, end_date.')
                    ->schema([
                        KeyValue::make('args')
                            ->label('Settings')
                            ->keyLabel('Setting')
                            ->valueLabel('Value')
                            ->addActionLabel('Add setting')
                            ->default(['max' => '5']),
                    ]),
                Section::make('Embed code')
                    ->schema([
                        Placeholder::make('embed')
                            ->label('Paste into any page (WordPress, Statamic, plain HTML)')
                            // The section is hidden on create, so there is always a record.
                            ->content(fn (Widget $record): HtmlString => new HtmlString(
                                '<pre style="white-space:pre-wrap;font-size:.8rem;background:#0f172a;color:#e2e8f0;padding:.75rem;border-radius:.5rem">'
                                    .e('<div class="lwcw" data-options="id='.$record->id.'&format=html"></div>'."\n"
                                    .'<script type="text/javascript" id="lw_lwcw" src="'.url('/livewhale/theme/core/scripts/lwcw.js').'"></script>')
                                    .'</pre>',
                            )),
                    ])->hiddenOn('create'),
            ]);
    }
}
