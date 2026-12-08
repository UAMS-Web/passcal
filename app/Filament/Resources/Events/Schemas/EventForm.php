<?php

declare(strict_types=1);

// cspell:ignore Waitlist

namespace App\Filament\Resources\Events\Schemas;

use App\Filament\Support\GroupScope;
use App\Models\Event;
use App\Services\Accessibility\AuthorHtmlSanitizer;
use App\Services\Sync\HtmlSanitizer;
use Closure;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Illuminate\Contracts\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Support\HtmlString;

/**
 * Authoring form built around the accessibility gate (PLAN §6): rich-text
 * fields use locked-down editors whose toolbars can't produce gate violations
 * (no colors, no tables, no inline images, headings fixed at h3), and
 * everything rich passes through AuthorHtmlSanitizer on save — the toolbar is
 * UX, the sanitizer is the boundary.
 */
class EventForm
{
    /** Description: the only fully rich field. */
    private const array DESCRIPTION_TOOLBAR = [
        ['bold', 'italic', 'link'],
        ['h3'],
        ['bulletList', 'orderedList', 'blockquote'],
        ['undo', 'redo'],
    ];

    /** Online instructions: minimal — no headings or blockquote. */
    private const array MINIMAL_TOOLBAR = [
        ['bold', 'italic', 'link'],
        ['bulletList', 'orderedList'],
        ['undo', 'redo'],
    ];

    public static function configure(Schema $schema): Schema
    {
        $sanitize = fn (?string $state) => app(AuthorHtmlSanitizer::class)->sanitize($state);

        return $schema
            ->components([
                Placeholder::make('a11y_failures')
                    ->label('Accessibility issues to fix before this can publish')
                    ->columnSpanFull()
                    ->visible(fn (?Event $record): bool => filled($record->a11y_report['failures'] ?? null))
                    ->content(fn (Event $record): HtmlString => new HtmlString(
                        '<ul style="list-style:disc;padding-left:1.25rem;color:#b91c1c">'
                        .collect($record->a11y_report['failures'] ?? [])
                            ->map(fn ($f): string => '<li><strong>WCAG '.e($f['criterion']).':</strong> '.e($f['message']).'</li>')
                            ->implode('')
                        .'</ul>',
                    )),

                Section::make('Event')
                    ->columns(2)
                    ->schema([
                        TextInput::make('title')->required()->maxLength(255)->columnSpanFull(),
                        Select::make('group_id')
                            ->relationship('group', 'name', fn (Builder $query): Builder => GroupScope::limitGroups($query))
                            ->rule(fn (): mixed => GroupScope::groupRule())
                            ->label('Calendar')->searchable()->required()->live(),
                        TextInput::make('url')->url()->label('More-info URL')
                            ->helperText('Optional link to an existing page about this event.'),
                        Textarea::make('summary')
                            ->columnSpanFull()
                            ->rows(2)
                            ->maxLength(300)
                            ->helperText('Short plain-text teaser shown in listings. No formatting.')
                            ->dehydrateStateUsing(fn (?string $state): ?string => filled($state) ? trim(strip_tags($state)) : null),
                        RichEditor::make('description')
                            ->columnSpanFull()
                            ->toolbarButtons(self::DESCRIPTION_TOOLBAR)
                            ->helperText('Supports bold, italic, links, lists, headings, and quotes. Colors, tables, and pasted formatting are removed automatically — link text should say where the link goes.')
                            ->dehydrateStateUsing($sanitize),
                    ]),

                Section::make('When')
                    ->columns(2)
                    ->schema([
                        DateTimePicker::make('starts_at')->required()->seconds(false),
                        DateTimePicker::make('ends_at')->seconds(false),
                        Select::make('timezone')
                            // An event keeps the zone it already has, so an unrelated edit still saves.
                            ->options(function (?Event $record): array {
                                $zones = [
                                    'America/Chicago' => 'Central (America/Chicago)',
                                    'America/New_York' => 'Eastern (America/New_York)',
                                ];

                                return $record instanceof Event ? $zones + [$record->timezone => $record->timezone] : $zones;
                            })
                            ->default('America/Chicago')->required(),
                        Toggle::make('is_all_day')->label('All-day event')->inline(false),
                        Toggle::make('is_multi_day')->label('Multi-day event')->inline(false),
                    ]),

                Section::make('Where')
                    ->columns(2)
                    ->schema([
                        TextInput::make('location_text')->label('Location')->maxLength(255),
                        Select::make('place_id')->relationship('place', 'title', fn (EloquentBuilder $query) => $query->where('is_preset', true))
                            ->label('Saved place')->searchable()->nullable(),
                        Toggle::make('is_online')->label('Online event')->live()->inline(false),
                        TextInput::make('online_url')->url()->label('Join URL')
                            ->visible(fn (Get $get): mixed => $get('is_online')),
                        TextInput::make('online_button_label')->label('Join button label')
                            ->visible(fn (Get $get): mixed => $get('is_online'))
                            ->placeholder('Join online'),
                        RichEditor::make('online_instructions')
                            ->columnSpanFull()
                            ->visible(fn (Get $get): mixed => $get('is_online'))
                            ->toolbarButtons(self::MINIMAL_TOOLBAR)
                            ->dehydrateStateUsing($sanitize),
                    ]),

                Section::make('Contact & cost')
                    ->columns(3)
                    ->schema([
                        TextInput::make('contact_name')->label('Contact name')->maxLength(255),
                        TextInput::make('contact_email')->label('Contact email')->email()->maxLength(255),
                        TextInput::make('contact_phone')->label('Contact phone')->tel()->maxLength(40),
                        TextInput::make('cost')->maxLength(255)->columnSpan(2)
                            ->placeholder('Free'),
                        Placeholder::make('legacy_contact')
                            ->label('Imported contact info (replaced by the fields above once filled in)')
                            ->columnSpanFull()
                            ->visible(fn (?Event $record): bool => filled($record?->contact_info) && blank($record->contact_name) && blank($record->contact_email))
                            ->content(fn (Event $record): HtmlString => new HtmlString(
                                '<div style="color:#6b7280">'
                                .app(HtmlSanitizer::class)->sanitize($record->contact_info)
                                .'</div>',
                            )),
                    ]),

                Section::make('Publishing')
                    ->columns(3)
                    ->schema([
                        Select::make('status')->options(fn (Get $get, ?Event $record): array => array_filter(
                            [
                                'draft' => 'Draft', 'pending' => 'Pending review',
                                'published' => 'Published', 'hidden' => 'Hidden',
                            ],
                            // The form is only rendered for a signed-in user, so the null-safe call cannot see a guest.
                            // @pest-mutate-ignore: RemoveNullSafeOperator
                            fn (string $key): bool => $key !== 'published' || $record?->status === 'published' || auth()->user()?->canPublishIn(self::groupId($get)),
                            ARRAY_FILTER_USE_KEY,
                        ))->rule(fn (Get $get, ?Event $record): Closure => function (string $attribute, mixed $value, Closure $fail) use ($get, $record): void {
                            // An event already published keeps its status when an editor saves other changes.
                            // Same reason as the options above: a signed-in user.
                            // @pest-mutate-ignore: RemoveNullSafeOperator
                            if ($value === 'published' && $record?->status !== 'published' && ! auth()->user()?->canPublishIn(self::groupId($get))) {
                                $fail('You may not publish events in this group.');
                            }
                        })->required()->default('draft')
                            ->helperText('Publishing always re-runs the accessibility checks.'),
                        Select::make('visibility')->options([
                            'public' => 'Everyone', 'sso' => 'UAMS login required',
                            'link_only' => 'Direct link only', 'group_only' => 'Group only',
                        ])->required()->default('public'),
                        TextInput::make('slug')->maxLength(255)
                            ->helperText('Leave blank to generate from the title.'),
                        Toggle::make('is_starred')->label('Featured')->inline(false),
                        Toggle::make('is_canceled')->label('Canceled')->inline(false),
                    ]),

                Section::make('Registration')
                    ->columns(3)
                    ->collapsed()
                    ->schema([
                        Toggle::make('has_registration')->label('Enable registration')->live()->inline(false),
                        TextInput::make('registration_limit')->numeric()->minValue(1)
                            ->visible(fn (Get $get): mixed => $get('has_registration')),
                        Toggle::make('has_wait_list')->label('Waitlist when full')->live()->inline(false)
                            ->visible(fn (Get $get): mixed => $get('has_registration')),
                        TextInput::make('wait_list_limit')->numeric()->minValue(1)
                            ->visible(fn (Get $get): bool => $get('has_registration') && $get('has_wait_list')),
                        DateTimePicker::make('registration_opens_at')->seconds(false)
                            ->visible(fn (Get $get): mixed => $get('has_registration')),
                        DateTimePicker::make('registration_closes_at')->seconds(false)
                            ->visible(fn (Get $get): mixed => $get('has_registration')),
                    ]),
            ]);
    }

    /** The group the form holds, or null while none is chosen. */
    private static function groupId(Get $get): ?int
    {
        $id = $get('group_id');

        // The relationship selector hands the group id over as an integer, so the cast is a no-op here.
        // @pest-mutate-ignore: RemoveIntegerCast
        return is_numeric($id) ? (int) $id : null;
    }
}
