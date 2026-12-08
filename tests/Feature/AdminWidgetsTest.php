<?php

/**
 * The widget builder screens: App\Filament\Resources\Widgets.
 */

declare(strict_types=1);

// cspell:ignore passcal lwcw Dont livewhale

use App\Filament\Resources\Widgets\WidgetResource;
use App\Models\Widget;
use Filament\Forms\Components\KeyValue;
use Filament\Schemas\Components\Section;
use Livewire\Livewire;

beforeEach(function (): void {
    actingAsPanelAdmin();
});

it('lists widgets and offers to create, edit and delete them', function (): void {
    expect(array_keys(WidgetResource::getPages()))->toBe(['index', 'create', 'edit']);

    $list = Livewire::test(WidgetResource::getPages()['index']->getPage());

    expect(tableShape(tableOf($list)))->toBe([
        'columns' => [
            'group.name' => 'Group: search',
            'title' => 'Title: search',
            'name' => 'Name: search',
            'type' => 'Type: search',
            'created_at' => 'Created at: sort toggle hidden datetime',
            'updated_at' => 'Updated at: sort toggle hidden datetime',
        ],
        'filters' => [],
        'record' => ['EditAction'],
        'toolbar' => ['BulkActionGroup' => ['DeleteBulkAction']],
    ])->and(actionNames(headerActionsOf($list)))->toBe(['CreateAction']);

    $widget = Widget::create(['title' => 'W']);
    $edit = Livewire::test(WidgetResource::getPages()['edit']->getPage(), ['record' => $widget->id]);

    expect(actionNames(headerActionsOf($edit)))->toBe(['DeleteAction']);
});

it('starts a new widget showing five events, with no embed code yet', function (): void {
    $page = Livewire::test(WidgetResource::getPages()['create']->getPage())
        ->assertSee('Internal name, shown in this list only.')
        ->assertSee('Owned by group')
        ->assertSee('Event settings')
        ->assertSee('These map to the feed filters.')
        ->assertSee('Value')
        ->assertSee('Add setting')
        ->assertDontSee('Embed code')
        ->assertFormSet(function (array $state): array {
            /** @var array{args: array<array-key, mixed>} $state */
            expect(array_values($state['args']))->toBe([['key' => 'max', 'value' => '5']]);

            return [];
        });

    $form = schemaOf($page);
    $headings = collect($form->getFlatComponents(withHidden: true))
        ->filter(fn (object $c): bool => $c instanceof Section)
        ->map(fn (Section $c): string => plainText($c->getHeading()))->values()->all();

    expect($headings)->toBe(['Widget', 'Event settings', 'Embed code'])
        ->and(narrowTo($form->getFlatFields()['args'], KeyValue::class)->getKeyLabel())->toBe('Setting');

    expect(formShape($form))->toBe([
        'title' => 'TextInput Title: required',
        'group_id' => 'Select Owned by group:',
        'args' => "KeyValue Settings: default=array (\n  'max' => '5',\n)",
    ]);
});

it('shows a saved widget the markup to paste, naming that widget', function (): void {
    $widget = Widget::create(['title' => 'W']);

    Livewire::test(WidgetResource::getPages()['edit']->getPage(), ['record' => $widget->id])
        ->assertSee('Embed code')
        ->assertSee('Paste into any page (WordPress, Statamic, plain HTML)')
        ->assertSeeHtml('<pre style="white-space:pre-wrap;font-size:.8rem;background:#0f172a;color:#e2e8f0;padding:.75rem;border-radius:.5rem">'
            .e('<div class="lwcw" data-options="id='.$widget->id.'&format=html"></div>'."\n"
            .'<script type="text/javascript" id="lw_lwcw" src="'.url('/livewhale/theme/core/scripts/lwcw.js').'"></script>')
            .'</pre>');
});
