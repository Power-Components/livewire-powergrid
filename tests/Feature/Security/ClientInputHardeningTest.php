<?php

// What the browser may send to a grid.

use Illuminate\Support\Facades\DB;
use Livewire\Exceptions\MethodNotFoundException;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;
use PowerComponents\LivewirePowerGrid\{Column, PowerGridComponent, PowerGridFields};
use PowerComponents\LivewirePowerGrid\Components\Exports\Export;
use PowerComponents\LivewirePowerGrid\Facades\{Filter, PowerGrid, Rule};
use PowerComponents\LivewirePowerGrid\Livewire\Detail;
use PowerComponents\LivewirePowerGrid\Tests\Concerns\Models\Dish;
use PowerComponents\LivewirePowerGrid\Traits\WithExport;

uses()->group('security');

class ClientInputHardeningTable extends PowerGridComponent
{
    use WithExport;

    public string $tableName = 'client-input-hardening';

    public function datasource(): mixed
    {
        return Dish::query();
    }

    public function setUp(): array
    {
        return [
            PowerGrid::exportable('hardening')->type('csv'),
            PowerGrid::header()->showSoftDeletes(),
            PowerGrid::footer()->showPerPage(10),
        ];
    }

    public function fields(): PowerGridFields
    {
        return PowerGrid::fields()->add('id')->add('name');
    }

    public function columns(): array
    {
        return [
            Column::make('Id', 'id'),
            Column::make('Name', 'name'),
            Column::make('Stored at', 'stored_at')->hidden(),
        ];
    }

    public function filters(): array
    {
        return [Filter::inputText('name')];
    }
}

class ClientInputPlainTable extends PowerGridComponent
{
    public string $tableName = 'client-input-plain';

    // The component has its own defaults, hooks and members.
    public string $loadingComponent = '';

    public string $primaryKey = 'id';

    public string $note = '';

    public array $saved = [];

    public function updatingSetUp(): void {}

    public function updatingTableName(): void {}

    public function renderNote(): void
    {
        $this->note = 'rendered';
    }

    public function onUpdatedEditable(string|int $id, string $field, string $value): void
    {
        $this->saved[] = [$field, $value];
    }

    public function onUpdatedToggleable(string|int $id, string $field, string $value): void
    {
        $this->saved[] = [$field, $value];
    }

    public function datasource(): mixed
    {
        return Dish::query();
    }

    public function setUp(): array
    {
        return [PowerGrid::footer()->showPerPage(10)];
    }

    public function fields(): PowerGridFields
    {
        return PowerGrid::fields()->add('id')->add('name')->add('price')->add('in_stock')->add('calories');
    }

    public function columns(): array
    {
        return [
            Column::make('Id', 'id'),
            Column::make('Name', 'name')->editOnClick(),
            Column::make('Price', 'price')->editOnClick(hasPermission: false),
            Column::make('In stock', 'in_stock')->toggleable(),
            Column::make('Calories', 'calories')->toggleable(hasPermission: false),
        ];
    }
}

class ClientInputRulesTable extends ClientInputPlainTable
{
    public string $tableName = 'client-input-rules';

    public function actionRules($row): array
    {
        return [
            Rule::rows()->when(fn ($row) => $row->id === 1)->enableEditOnClick()->showToggleable(),
            Rule::rows()->when(fn ($row) => $row->id === 2)->disableEditOnClick()->hideToggleable(),
        ];
    }
}

class ClientInputRulesJoinTable extends ClientInputRulesTable
{
    public function datasource(): mixed
    {
        return Dish::query()->join('categories', 'categories.id', '=', 'dishes.category_id')->select('dishes.*');
    }
}

class ClientInputRulesUnionTable extends ClientInputRulesTable
{
    public function datasource(): mixed
    {
        return Dish::query()->where('id', '>', 2)->unionAll(Dish::query()->where('id', '<=', 2));
    }
}

class ClientInputRulesQueryTable extends ClientInputRulesTable
{
    public function datasource(): mixed
    {
        return DB::table('dishes as d')->join('categories', 'categories.id', '=', 'd.category_id')->select('d.*');
    }
}

class ClientInputRulesCollectionTable extends ClientInputRulesTable
{
    public function datasource(): mixed
    {
        return Dish::query()->get();
    }
}

class ClientInputRelationTable extends ClientInputPlainTable
{
    public function filters(): array
    {
        return [Filter::inputText('category_name')->filterRelation('category', 'name')];
    }
}

it('keeps the state that is set on the server', function (string $path, mixed $value) {
    Livewire::test(ClientInputHardeningTable::class)->set($path, $value);
})->with([
    'column' => ['columns.1.field', 'stored_at'],
    'theme' => ['theme.root', 'x'],
    'checkbox attribute' => ['checkboxAttribute', 'stored_at'],
    'radio attribute' => ['radioAttribute', 'stored_at'],
    'enabled filters' => ['enabledFilters', []],
    'persist prefix' => ['persistPrefix', 'x'],
    'export job' => ['exportableJobClass', 'x'],
    'export batch' => ['batchId', 'x'],
    'export options' => ['setUp.exportable.fileName', 'x'],
    'soft deletes option' => ['setUp.header.softDeletes', true],
    'soft deletes option, nested' => ['setUp.header.softDeletes.0', true],
    'included view' => ['setUp.header.includeViewOnTop', 'x'],
])->throws(CannotUpdateLockedPropertyException::class);

it('keeps the state that is set on the server when the component has its own defaults and hooks', function (string $path, mixed $value) {
    Livewire::test(ClientInputPlainTable::class)->set($path, $value);
})->with([
    'loading component' => ['loadingComponent', 'x'],
    'primary key' => ['primaryKey', 'name'],
    'table name' => ['tableName', 'x'],
    'set up' => ['setUp', []],
    'set up section' => ['setUp.footer', ['perPage' => 25]],
    'new set up section' => ['setUp.header', ['searchInput' => true]],
    'pagination' => ['setUp.footer.pagination', 'x'],
    'rows per page, nested' => ['setUp.footer.perPage.0', 25],
    'cache' => ['setUp.cache.prefix', 'x'],
    'detail' => ['setUp.detail.view', 'x'],
])->throws(CannotUpdateLockedPropertyException::class);

it('changes the state that belongs to the browser', function (string $path, mixed $value) {
    Livewire::test(ClientInputPlainTable::class)->set($path, $value)->assertSet($path, $value);
})->with([
    'rows per page' => ['setUp.footer.perPage', 25],
    'search' => ['search', 'Pastel'],
    'filters' => ['filters.input_text.name', 'Pastel'],
    'ticked rows' => ['checkboxValues', ['1']],
    'sort direction' => ['sortDirection', 'desc'],
    'property of the application' => ['note', 'x'],
]);

it('keeps the properties of the detail row', function (string $path) {
    Livewire::test(Detail::class, ['view' => 'a', 'options' => ['a' => 1], 'rowId' => 1])->set($path, 'b');
})->with(['view', 'options.a', 'row', 'rowId'])->throws(CannotUpdateLockedPropertyException::class);

it('does not call the methods that configure the grid', function (string $method, array $params) {
    Livewire::test(ClientInputHardeningTable::class)->call($method, ...$params);
})->with([
    ['showCheckBox', ['name']],
    ['showRadioButton', ['name']],
    ['datasource', []],
    ['runOnQueue', ['App\\Jobs\\Example', 'csv']],
])->throws(MethodNotFoundException::class);

it('calls a method of the application', function () {
    Livewire::test(ClientInputPlainTable::class)->call('renderNote')->assertSet('note', 'rendered');
});

it('loads a lazy grid', function () {
    $grid = Livewire::test(ClientInputPlainTable::class, ['lazy' => true]);

    expect(preg_match("/__lazyLoad\\('([^']+)'\\)/", html_entity_decode($grid->html(), ENT_QUOTES), $match))->toBe(1);

    $grid->call('__lazyLoad', $match[1])->assertSee('Calories');
});

it('applies only declared filters', function () {
    $name = Dish::query()->orderBy('id')->value('name');
    $test = Livewire::test(ClientInputHardeningTable::class)
        ->set('filters', ['input_text' => ['stored_at' => 'no-such-value'], 'input_text_options' => ['stored_at' => 'is']])
        ->call('$refresh');
    expect($test->html())->toContain($name);
});

it('filters by the relation of a filter', function () {
    $sql = [];
    DB::listen(function ($query) use (&$sql) {
        $sql[] = $query->sql;
    });

    Livewire::test(ClientInputRelationTable::class)
        ->set('filters', ['input_text' => ['name' => 'Pastel'], 'input_text_options' => ['name' => 'contains']]);

    expect(implode(' ', $sql))->not->toMatch('/where.*name/i');
});

it('toggles the columns of the menu', function () {
    $grid = Livewire::test(ClientInputHardeningTable::class)->call('toggleColumn', 'name')->call('toggleColumn', 'stored_at');

    expect(collect($grid->get('columns'))->mapWithKeys(fn ($column) => [data_get($column, 'field') => data_get($column, 'hidden')])->all())
        ->toMatchArray(['id' => false, 'name' => true, 'stored_at' => true]);
});

it('still applies a filter for a declared column', function () {
    $name = Dish::query()->orderBy('id')->value('name');
    $test = Livewire::test(ClientInputHardeningTable::class)
        ->set('filters', ['input_text' => ['name' => 'no-such-value'], 'input_text_options' => ['name' => 'is']])
        ->call('$refresh');
    expect($test->html())->not->toContain($name);
});

it('shows trashed rows when the grid has the option', function (string $table, bool $applied) {
    $dish = Dish::query()->orderBy('id')->first();
    $dish->delete();

    $test = Livewire::test($table)->set('softDeletes', 'withTrashed');

    expect(str_contains($test->html(), $dish->name))->toBe($applied);
})->with([
    'enabled' => [ClientInputHardeningTable::class, true],
    'not enabled' => [ClientInputPlainTable::class, false],
]);

it('saves the cells that can be edited', function (string $table, int $id, string $action, string $field, bool $saved) {
    Livewire::test($table)
        ->call($action, (string) $id, $field, '1')
        ->assertSet('saved', $saved ? [[$field, '1']] : []);
})->with([
    'edit' => [ClientInputPlainTable::class, 1, 'inputTextChanged', 'name', true],
    'edit without permission' => [ClientInputPlainTable::class, 1, 'inputTextChanged', 'price', false],
    'edit of another column' => [ClientInputPlainTable::class, 1, 'inputTextChanged', 'in_stock', false],
    'edit of a property' => [ClientInputPlainTable::class, 1, 'inputTextChanged', 'tableName', false],
    'toggle' => [ClientInputPlainTable::class, 1, 'toggleableChanged', 'in_stock', true],
    'toggle without permission' => [ClientInputPlainTable::class, 1, 'toggleableChanged', 'calories', false],
    'toggle of another column' => [ClientInputPlainTable::class, 1, 'toggleableChanged', 'price', false],
    'edit, rule allows' => [ClientInputRulesTable::class, 1, 'inputTextChanged', 'price', true],
    'edit, rule denies' => [ClientInputRulesTable::class, 2, 'inputTextChanged', 'name', false],
    'edit, no rule' => [ClientInputRulesTable::class, 3, 'inputTextChanged', 'name', true],
    'edit, no row' => [ClientInputRulesTable::class, 999999, 'inputTextChanged', 'name', false],
    'toggle, rule allows' => [ClientInputRulesTable::class, 1, 'toggleableChanged', 'calories', true],
    'toggle, rule denies' => [ClientInputRulesTable::class, 2, 'toggleableChanged', 'in_stock', false],
]);

it('reads the row rules of every datasource', function (string $table) {
    Livewire::test($table)
        ->call('inputTextChanged', '1', 'price', '1')
        ->call('inputTextChanged', '2', 'name', '1')
        ->call('inputTextChanged', '3', 'name', '1')
        ->assertSet('saved', [['price', '1'], ['name', '1']]);
})->with([
    'join' => ClientInputRulesJoinTable::class,
    'union' => ClientInputRulesUnionTable::class,
    'query builder' => ClientInputRulesQueryTable::class,
    'collection' => ClientInputRulesCollectionTable::class,
]);

it('renders the enabled filters', function () {
    Livewire::test(ClientInputPlainTable::class)
        ->call('addEnabledFilters', "chef's", 'Chef')
        ->assertSeeHtml('clearFilter(\'chef\u0027s\')');
});

it('exports numbers and text', function (string $value, string $exported) {
    $column = Column::make('Name', 'name');
    $column->hidden = false;

    $data = (new class() extends Export {})->prepare(collect([(object) ['name' => $value]]), [$column], false);

    expect($data['rows'][0]['Name'])->toBe($exported);
})->with([
    ['Pastel', 'Pastel'],
    ['-5', '-5'],
    ['+5.50', '+5.50'],
    ['-1.234,56', '-1.234,56'],
    ['-10%', '-10%'],
    ['=1+1', "'=1+1"],
    ['+A1', "'+A1"],
    [' @A1', "' @A1"],
    ['-1+A1', "'-1+A1"],
]);
