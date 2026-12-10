<?php

use Illuminate\Support\Collection;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use PowerComponents\LivewirePowerGrid\{Column, PowerGridComponent, PowerGridFields};
use PowerComponents\LivewirePowerGrid\Facades\{PowerGrid, Rule};
use PowerComponents\LivewirePowerGrid\Plugins\InlineEdit\InlineEditPlugin;
use PowerComponents\LivewirePowerGrid\Tests\Concerns\Models\Dish;

uses()->group('plugins');

/** @param  Closure(): list<Column>  $columns */
function inlineEditComponent(Closure $columns, ?Closure $transform = null): PowerGridComponent
{
    $component = new class() extends PowerGridComponent
    {
        public string $tableName = 'inline-edit';

        public static ?Closure $columnsUsing = null;

        public static ?Closure $transformUsing = null;

        /** @var list<array<string, mixed>> */
        public array $log = [];

        public function datasource()
        {
            return Dish::query();
        }

        public function transformQuery(mixed $query): mixed
        {
            return self::$transformUsing ? (self::$transformUsing)($query) : $query;
        }

        public function fields(): PowerGridFields
        {
            return PowerGrid::fields()->add('id')->add('name')->add('price')->add('in_stock')->add('diet')->add('produced_at');
        }

        public function columns(): array
        {
            return (self::$columnsUsing)();
        }

        public function afterEdit(mixed $record, string $field, mixed $value): void
        {
            $this->log[] = ['hook' => 'table', 'field' => $field, 'value' => $value];
        }

        public function onPluginUpdated(string $plugin, string $event, array $params): void
        {
            $this->log[] = ['hook' => 'plugin', ...$params];
        }
    };

    $component::$columnsUsing = $columns;
    $component::$transformUsing = $transform;
    $component->columns = $component->columns();
    $component->resolvePlugins();

    return $component;
}

function inlineEditDish(array $attributes = []): Dish
{
    return Dish::create([
        'name' => 'Pizza',
        'price' => 10,
        'category_id' => 1,
        'chef_id' => 1,
        'diet' => 1,
        'calories' => 100,
        'stored_at' => '1',
        'in_stock' => false,
        'produced_at' => '2026-01-02 10:00:00',
        ...$attributes,
    ]);
}

function inlineEdit(PowerGridComponent $component, string $field, mixed $id, mixed $value): array
{
    return $component->getPlugins()['inlineEdit']->inlineEdit($field, $id, $value);
}

beforeEach(function () {
    PowerGrid::plugins([InlineEditPlugin::class]);
    Dish::query()->forceDelete();
});

it('saves a validated value through Eloquent', function () {
    $dish = inlineEditDish();
    $component = inlineEditComponent(fn () => [
        Column::add()->title('Name')->field('name')->editable()->rules(['required', 'string', 'max:20']),
    ]);

    expect(inlineEdit($component, 'name', $dish->id, 'Calzone'))->toBe(['ok' => true])
        ->and($dish->fresh()->name)->toBe('Calzone')
        ->and($component->log)->toBe([['hook' => 'table', 'field' => 'name', 'value' => 'Calzone']]);
});

it('returns the first validation error and keeps the stored value', function () {
    $dish = inlineEditDish();
    $component = inlineEditComponent(fn () => [
        Column::add()->title('Name')->field('name')->editable()->rules(['required', 'max:5']),
    ]);

    $result = inlineEdit($component, 'name', $dish->id, 'Much too long');

    expect($result['ok'])->toBeFalse()
        ->and($result['error'])->toContain('Name')
        ->and($dish->fresh()->name)->toBe('Pizza')
        ->and($component->log)->toBe([]);
});

it('passes the model to rules, saveUsing and after callbacks in order', function () {
    $dish = inlineEditDish();
    $calls = [];

    $component = inlineEditComponent(function () use (&$calls) {
        return [
        Column::add()->title('Name')->field('name')
            ->editable(after: function (Dish $model, $value) use (&$calls) {
                $calls[] = "after:{$model->name}:{$value}";
            })
            ->rules(function (Dish $model) use (&$calls) {
                $calls[] = "rules:{$model->name}";

                return ['required'];
            })
            ->saveUsing(function (Dish $model, $value) use (&$calls) {
                $calls[] = 'save';
                $model->update(['name' => strtoupper($value)]);
            }),
        ];
    });

    inlineEdit($component, 'name', $dish->id, 'calzone');

    expect($calls)->toBe(['rules:Pizza', 'save', 'after:CALZONE:calzone'])
        ->and($dish->fresh()->name)->toBe('CALZONE');
});

it('checks the value against its editor', function (Closure $column, string $field, mixed $value, bool $ok) {
    $dish = inlineEditDish();
    $component = inlineEditComponent(fn () => [$column()]);

    expect(inlineEdit($component, $field, $dish->id, $value)['ok'])->toBe($ok);
})->with([
    'number accepts numeric' => [fn () => Column::add()->field('price')->editableAsNumber(), 'price', '12.5', true],
    'number rejects text' => [fn () => Column::add()->field('price')->editableAsNumber(), 'price', 'cheap', false],
    'date accepts Y-m-d' => [fn () => Column::add()->field('produced_at')->editableAsDate(), 'produced_at', '2026-03-04', true],
    'date rejects another format' => [fn () => Column::add()->field('produced_at')->editableAsDate(), 'produced_at', '04/03/2026', false],
    'datetime accepts minutes' => [fn () => Column::add()->field('produced_at')->editableAsDateTime(), 'produced_at', '2026-03-04 09:30', true],
    'datetime rejects seconds' => [fn () => Column::add()->field('produced_at')->editableAsDateTime(), 'produced_at', '2026-03-04 09:30:10', false],
    'datetime format kept without editor rules' => [fn () => Column::add()->field('produced_at')->editableAsDateTime()->withoutEditorRules(), 'produced_at', 'tomorrow', false],
    'checkbox accepts boolean' => [fn () => Column::add()->field('in_stock')->editableAsCheckbox(), 'in_stock', true, true],
    'toggle rejects text' => [fn () => Column::add()->field('in_stock')->editableAsToggle(), 'in_stock', 'maybe', false],
    'dropdown accepts an option' => [fn () => Column::add()->field('diet')->editableAsDropdown([1 => 'Vegan', 2 => 'Vegetarian']), 'diet', 2, true],
    'dropdown rejects an unlisted value' => [fn () => Column::add()->field('diet')->editableAsDropdown([1 => 'Vegan', 2 => 'Vegetarian']), 'diet', 9, false],
    'dropdown accepts the stored value' => [fn () => Column::add()->field('diet')->editableAsDropdown([2 => 'Vegetarian']), 'diet', 1, true],
    'dropdown with typed entries' => [fn () => Column::add()->field('diet')->editableAsDropdown(fn () => [['value' => 3, 'label' => 'Keto']]), 'diet', 3, true],
    'withoutEditorRules lets the rules decide' => [fn () => Column::add()->field('diet')->editableAsDropdown([1 => 'Vegan'])->withoutEditorRules()->rules(['in:1,5']), 'diet', 5, true],
    'null passes unless required' => [fn () => Column::add()->field('price')->editableAsNumber()->saveUsing(fn () => null), 'price', null, true],
    'null fails when required' => [fn () => Column::add()->field('price')->editableAsNumber()->rules(['required']), 'price', null, false],
    'array value for a text editor' => [fn () => Column::add()->field('name')->editable(), 'name', ['x'], false],
]);

it('stores checkbox values as booleans', function () {
    $dish = inlineEditDish();
    $component = inlineEditComponent(fn () => [Column::add()->field('in_stock')->editableAsToggle()]);

    inlineEdit($component, 'in_stock', $dish->id, 'true');

    expect($dish->fresh()->in_stock)->toBeTrue();
});

it('validates multiselect items and saves them with saveUsing', function () {
    $dish = inlineEditDish();
    $saved = null;
    $component = inlineEditComponent(function () use (&$saved) {
        return [
            Column::add()->field('name')
                ->editableAsMultiSelect(['news' => 'News', 'events' => 'Events'])
                ->saveUsing(function (Dish $model, $value) use (&$saved) {
                    $saved = $value;
                }),
        ];
    });

    expect(inlineEdit($component, 'name', $dish->id, ['news', 'spam'])['ok'])->toBeFalse()
        ->and(inlineEdit($component, 'name', $dish->id, ['news', 'events'])['ok'])->toBeTrue()
        ->and($saved)->toBe(['news', 'events']);
});

it('refuses rows outside the scope, without permission or hidden by a rule', function () {
    $pizza = inlineEditDish();
    $sushi = inlineEditDish(['name' => 'Sushi']);
    $locked = inlineEditDish(['name' => 'Pizza Locked']);

    $component = inlineEditComponent(
        fn () => [Column::add()->field('name')->editable(fn (Dish $dish) => $dish->name !== 'Pizza Locked')],
        fn ($query) => $query->where('name', 'like', 'Pizza%'),
    );

    expect(inlineEdit($component, 'name', $sushi->id, 'Hacked')['ok'])->toBeFalse()
        ->and(inlineEdit($component, 'name', $locked->id, 'Hacked')['ok'])->toBeFalse()
        ->and(inlineEdit($component, 'name', '*', 'Hacked')['ok'])->toBeFalse()
        ->and(inlineEdit($component, 'name', $pizza->id, 'Ok')['ok'])->toBeTrue()
        ->and(Dish::query()->where('name', 'Hacked')->exists())->toBeFalse();
});

it('honours a row rule that hides the editor', function () {
    $dish = inlineEditDish(['name' => 'Locked']);

    $component = new class() extends PowerGridComponent
    {
        public string $tableName = 'inline-edit-rule';

        public function datasource()
        {
            return Dish::query();
        }

        public function actionRules(mixed $row): array
        {
            return [Rule::editOnClick('name')->when(fn ($row) => data_get($row, 'name') === 'Locked')->disable()];
        }

        public function columns(): array
        {
            return [Column::add()->field('name')->editable()];
        }
    };
    $component->columns = $component->columns();
    $component->resolvePlugins();

    expect(inlineEdit($component, 'name', $dish->id, 'Open')['ok'])->toBeFalse()
        ->and($dish->fresh()->name)->toBe('Locked');
});

it('refuses undeclared fields, the primary key and relation fields without saveUsing', function () {
    $dish = inlineEditDish();
    $component = inlineEditComponent(fn () => [
        Column::add()->field('id')->editableAsNumber(),
        Column::add()->field('category.name')->editable(),
        Column::add()->field('price')->rules(['numeric']),
    ]);

    expect(inlineEdit($component, 'id', $dish->id, 99)['ok'])->toBeFalse()
        ->and(inlineEdit($component, 'category.name', $dish->id, 'x')['ok'])->toBeFalse()
        ->and(inlineEdit($component, 'price', $dish->id, 1)['ok'])->toBeFalse()
        ->and(inlineEdit($component, 'calories', $dish->id, 1)['ok'])->toBeFalse()
        ->and($dish->fresh()->id)->toBe($dish->id);
});

it('hands collection rows without saveUsing to onPluginUpdated', function () {
    $component = new class() extends PowerGridComponent
    {
        public string $tableName = 'inline-edit-collection';

        /** @var list<array<string, mixed>> */
        public array $captured = [];

        public function datasource(): Collection
        {
            return collect([['id' => 1, 'name' => 'Pizza']]);
        }

        public function onPluginUpdated(string $plugin, string $event, array $params): void
        {
            $this->captured[] = $params;
        }

        public function columns(): array
        {
            return [Column::add()->field('name')->editable()->rules(['required'])];
        }
    };
    $component->columns = $component->columns();
    $component->resolvePlugins();

    expect(inlineEdit($component, 'name', 1, 'Pasta')['ok'])->toBeTrue()
        ->and($component->captured)->toBe([['id' => '1', 'field' => 'name', 'value' => 'Pasta']]);
});

it('keeps editable() columns out of the legacy editOnClick plugin', function () {
    $component = inlineEditComponent(fn () => [Column::add()->field('name')->editable()]);

    expect($component->getPlugins())->toHaveKey('inlineEdit')
        ->not->toHaveKey('editable');
});

it('renders the editor only for rows the user may edit', function () {
    inlineEditDish();
    inlineEditDish(['name' => 'Pizza Locked']);

    $component = inlineEditComponent(fn () => [
        Column::add()->title('Name')->field('name')->editable(fn ($row) => data_get($row, 'name') !== 'Pizza Locked'),
        Column::add()->title('Diet')->field('diet')->editableAsDropdown([1 => 'Vegan']),
    ]);

    $html = Livewire::test($component::class)
        ->assertSeeHtml('x-data="pgInlinePopover"')
        ->assertSeeHtml('&quot;editor&quot;:&quot;text&quot;')
        ->assertSeeHtml('<option value="1" selected>Vegan</option>')
        ->assertSee('Pizza Locked')
        ->html();

    expect(substr_count($html, 'aria-label="Edit Name"'))->toBe(1)
        ->and(substr_count($html, 'x-data="pgInlinePopover"'))->toBe(1);
});

function inlineEditPartials(Testable $test): array
{
    $names = [];

    foreach (\Livewire\store($test->instance())->get('partialFragments') ?? [] as $renderUsing) {
        $names = [...$names, ...array_keys($renderUsing())];
    }

    return $names;
}

it('sends back only the edited cell', function () {
    $dish = inlineEditDish();
    $component = inlineEditComponent(fn () => [
        Column::add()->title('Name')->field('name')->editable(),
        Column::add()->title('Price')->field('price'),
    ]);

    $test = Livewire::test($component::class)->call('inlineEdit', 'name', $dish->id, 'Calzone');

    expect(inlineEditPartials($test))->toBe(["pg-cell-inline-edit-{$dish->id}-name"])
        ->and($dish->fresh()->name)->toBe('Calzone');
});

it('sends back every cell of the row with refreshRowOnEdit()', function () {
    $dish = inlineEditDish();
    $component = inlineEditComponent(fn () => [
        Column::add()->title('Name')->field('name')->editable()->refreshRowOnEdit(),
        Column::add()->title('Price')->field('price'),
    ]);

    $test = Livewire::test($component::class)->call('inlineEdit', 'name', $dish->id, 'Calzone');

    expect(inlineEditPartials($test))->toBe([
        "pg-cell-inline-edit-{$dish->id}-name",
        "pg-cell-inline-edit-{$dish->id}-price",
    ]);
});

it('sends back nothing when the value is rejected', function () {
    $dish = inlineEditDish();
    $component = inlineEditComponent(fn () => [
        Column::add()->title('Name')->field('name')->editable()->rules(['max:3']),
    ]);

    $test = Livewire::test($component::class)->call('inlineEdit', 'name', $dish->id, 'Calzone');

    expect(inlineEditPartials($test))->toBe([])
        ->and($dish->fresh()->name)->toBe('Pizza');
});
