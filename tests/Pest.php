<?php

/**
 * Pest configuration for a Laravel or Statamic application.
 */

declare(strict_types=1);

// cspell:ignore livewhale Toggleable Htmlable

use App\Models\Event;
use App\Models\Group;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Facades\Filament;
use Filament\Pages\Page;
use Filament\Schemas\Contracts\HasSchemas;
use Filament\Schemas\Schema as FilamentSchema;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use Livewire\Component;
use Livewire\Features\SupportTesting\Testable;
use Symfony\Component\HttpFoundation\Response;
use Tests\TestCase;

/*
 * Feature tests boot the application through Tests\TestCase. Unit tests do
 * not: Pest's default base is PHPUnit's own TestCase, which is what a unit
 * test of a plain class needs, and booting the framework for it only costs
 * time. A unit test that needs the container declares
 * `uses(Tests\TestCase::class);` in its own file.
 */
pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature');

/**
 * Runs a console command and returns its exit status and output lines.
 *
 * @param  array<array-key, mixed>  $parameters
 * @return array{0: int, 1: list<string>}
 */
function runCommand(string $command, array $parameters = []): array
{
    $status = Artisan::call($command, $parameters);

    return [$status, preg_split('/\r?\n/', rtrim(Artisan::output())) ?: []];
}

/**
 * A published event in a shared test group.
 *
 * @param  array<string, mixed>  $attributes
 */
function consoleEvent(array $attributes = []): Event
{
    $group = Group::firstOrCreate(['slug' => 'console'], ['name' => 'Console', 'timezone' => 'America/Chicago']);

    return Event::create(array_merge([
        'group_id' => $group->id, 'title' => 'Talk', 'status' => 'published', 'visibility' => 'public',
        'starts_at' => '2027-03-01 18:00:00', 'timezone' => 'UTC', 'recurrence' => 'none',
    ], $attributes));
}

/** An in-memory stand-in for the LiveWhale source database, with the tables the commands read. */
function fakeLiveWhale(): void
{
    config(['database.connections.livewhale' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => 'livewhale_']]);
    DB::purge('livewhale');
    $schema = Schema::connection('livewhale');

    $schema->create('events', function (Blueprint $table): void {
        $table->id();
        $table->integer('status');
        $table->string('eid')->nullable();
        $table->integer('is_canceled');
    });

    foreach (['groups', 'users', 'widgets', 'tags', 'events_categories', 'images', 'events_registrations'] as $name) {
        $schema->create($name, fn (Blueprint $table) => $table->id());
    }
}

/** Signs an administrator into the admin panel. */
function actingAsPanelAdmin(): User
{
    $admin = User::create(['name' => 'panel-admin', 'email' => 'panel-admin@test.test', 'password' => 'x', 'is_admin' => true]);
    // Inside a running test `test()` returns Pest's internal proxy, which forwards
    // the call to the test case; PHPStan reads its declared `TestCall` member instead.
    test()->actingAs($admin); // @phpstan-ignore method.notFound
    Filament::setCurrentPanel(Filament::getPanel('admin'));

    return $admin;
}

/**
 * Actions by class name, for comparing the ones a screen offers.
 *
 * @param  array<object>  $actions
 * @return list<string>
 */
function actionNames(array $actions): array
{
    return array_values(array_map(class_basename(...), $actions));
}

/**
 * The value, checked to be present. Fails the test when it is null.
 *
 * @template TValue
 *
 * @param  TValue|null  $value
 * @return TValue
 */
function present(mixed $value): mixed
{
    return $value ?? throw new UnexpectedValueException('Expected a value, got null.');
}

/**
 * The model as it is stored now. Fails the test when it is no longer stored.
 *
 * @template TModel of Model
 *
 * @param  TModel  $model
 * @return TModel
 */
function stored(Model $model): Model
{
    return $model->fresh() ?? throw new UnexpectedValueException(sprintf('%s %s is no longer stored.', $model::class, var_export($model->getKey(), true)));
}

/**
 * A datum the response's view was given, which must be a collection.
 *
 * @param  TestResponse<Response>  $response
 * @return Collection<array-key, mixed>
 */
function viewCollection(TestResponse $response, string $key): Collection
{
    return narrowTo($response->viewData($key), Collection::class);
}

/**
 * A datum the response's view was given, which must be a model of the class.
 *
 * @template TModel of Model
 *
 * @param  TestResponse<Response>  $response
 * @param  class-string<TModel>  $class
 * @return TModel
 */
function viewModel(TestResponse $response, string $key, string $class): Model
{
    return narrowTo($response->viewData($key), $class);
}

/**
 * A label or heading as text. Filament types them as `Htmlable|string|null`,
 * and an `Htmlable` is read through its markup.
 */
function plainText(Htmlable|string|null $value): string
{
    return $value instanceof Htmlable ? $value->toHtml() : (string) $value;
}

/**
 * The actions, each checked to be a single action rather than a group.
 *
 * @param  array<Action|ActionGroup>  $actions
 * @return list<Action>
 */
function singleActions(array $actions): array
{
    return array_map(fn (Action|ActionGroup $action): Action => narrowTo($action, Action::class), array_values($actions));
}

/**
 * The value, checked to be an instance of the class. Fails the test when it is
 * not. Filament hands back fields, columns and filters by their base type, so a
 * test that reads a subclass's settings names the class it expects here.
 *
 * @template T of object
 *
 * @param  class-string<T>  $class
 * @return T
 */
function narrowTo(mixed $value, string $class): object
{
    if (! $value instanceof $class) {
        throw new UnexpectedValueException(sprintf('Expected %s, got %s.', $class, get_debug_type($value)));
    }

    return $value;
}

/**
 * The table a Livewire test's component renders. Fails the test when the
 * component renders none.
 *
 * @param  Testable<Component>  $test
 */
function tableOf(Testable $test): Table
{
    $component = $test->instance();

    if (! $component instanceof HasTable) {
        throw new UnexpectedValueException(sprintf('%s renders no table.', $component::class));
    }

    return $component->getTable();
}

/**
 * A named schema of a Livewire test's component, its form by default. Fails
 * the test when the component has no schema by that name.
 *
 * @param  Testable<Component>  $test
 */
function schemaOf(Testable $test, string $name = 'form'): FilamentSchema
{
    $component = $test->instance();
    $schema = $component instanceof HasSchemas ? $component->getSchema($name) : null;

    if (! $schema instanceof FilamentSchema) {
        throw new UnexpectedValueException(sprintf('%s has no %s schema.', $component::class, $name));
    }

    return $schema;
}

/**
 * The header actions of the Filament page a Livewire test drives. Fails the
 * test when the component is not a page.
 *
 * @param  Testable<Component>  $test
 * @return array<Action|ActionGroup>
 */
function headerActionsOf(Testable $test): array
{
    $component = $test->instance();

    if (! $component instanceof Page) {
        throw new UnexpectedValueException(sprintf('%s is not a Filament page.', $component::class));
    }

    return $component->getCachedHeaderActions();
}

/**
 * What an admin list shows and offers, one short line per column.
 *
 * @return array{columns: array<string, string>, filters: list<string>, record: list<string>, toolbar: array<string, list<string>>}
 */
function tableShape(Table $table): array
{
    $columns = [];

    foreach ($table->getColumns() as $name => $column) {
        $flags = array_keys(array_filter([
            'search' => $column->isSearchable(),
            'sort' => $column->isSortable(),
            'toggle' => $column->isToggleable(),
            'hidden' => $column->isToggledHiddenByDefault(),
            'datetime' => method_exists($column, 'isDateTime') && $column->isDateTime(),
            'numeric' => method_exists($column, 'isNumeric') && $column->isNumeric(),
            'boolean' => method_exists($column, 'isBoolean') && $column->isBoolean(),
            'badge' => method_exists($column, 'isBadge') && $column->isBadge(),
        ]));
        $columns[$name] = trim(plainText($column->getLabel()).': '.implode(' ', $flags));
    }

    $toolbar = [];

    foreach ($table->getToolbarActions() as $action) {
        $toolbar[class_basename($action)] = $action instanceof ActionGroup ? actionNames($action->getActions()) : [];
    }

    return [
        'columns' => $columns,
        'filters' => array_keys($table->getFilters()),
        'record' => actionNames($table->getRecordActions()),
        'toolbar' => $toolbar,
    ];
}

/**
 * What an admin form asks for, one short line per field.
 *
 * @return array<string, string>
 */
function formShape(FilamentSchema $form): array
{
    /** @var array<string, string> $fields */
    $fields = [];

    foreach ($form->getFlatFields(withHidden: true) as $name => $field) {
        $default = $field->getDefaultState();
        $flags = array_keys(array_filter([
            'required' => $field->isRequired(),
            'default='.var_export($default, true) => $default !== null,
            'numeric' => method_exists($field, 'isNumeric') && $field->isNumeric(),
            'email' => method_exists($field, 'isEmail') && $field->isEmail(),
            'password' => method_exists($field, 'isPassword') && $field->isPassword(),
        ]));
        $fields[(string) $name] = trim(class_basename($field).' '.plainText($field->getLabel()).': '.implode(' ', $flags));
    }

    return $fields;
}
