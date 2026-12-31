<?php

// What the browser may send to a grid.

use Illuminate\Foundation\Auth\User;
use Illuminate\Support\Facades\{DB, File};
use Livewire\Exceptions\MethodNotFoundException;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;
use PowerComponents\LivewirePowerGrid\{Column, Detail, Exportable, Footer, Header, PowerGrid, PowerGridComponent, PowerGridFields};
use PowerComponents\LivewirePowerGrid\Components\Exports\Export;
use PowerComponents\LivewirePowerGrid\DataSource\Support\Sql;
use PowerComponents\LivewirePowerGrid\Facades\{Filter, Rule};
use PowerComponents\LivewirePowerGrid\Tests\Concerns\Models\Dish;
use PowerComponents\LivewirePowerGrid\Traits\WithExport;

uses()->group('security');

class HardeningTable extends PowerGridComponent
{
    use WithExport;

    public string $tableName = 'hardening';

    public array $files = [];

    public function mount(): void
    {
        parent::mount();

        $this->exportedFiles = $this->files;
    }

    public function datasource(): mixed
    {
        return Dish::query();
    }

    public function setUp(): array
    {
        return [
            Exportable::make('hardening')->type('csv'),
            Header::make()->showSoftDeletes(),
            Footer::make()->showPerPage(10),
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

class HardeningPlainTable extends PowerGridComponent
{
    public string $tableName = 'hardening-plain';

    // The component has its own defaults, hooks and members.
    public string $loadingComponent = '';

    public string $primaryKey = 'id';

    public string $note = '';

    public array $saved = [];

    public function updatingSetUp(): void
    {
    }

    public function updatingTableName(): void
    {
    }

    public function renderNote(): void
    {
        $this->note = 'rendered';
    }

    public function onUpdatedEditable(string|int $id, string $field, string $value): void
    {
        $this->saved[] = [$field, $value];
    }

    public function onUpdatedToggleable(string $id, string $field, string $value): void
    {
        $this->saved[] = [$field, $value];
    }

    public function datasource(): mixed
    {
        return Dish::query();
    }

    public function setUp(): array
    {
        return [
            Detail::make()->view('livewire-powergrid::tests.detail')->showCollapseIcon(),
            Footer::make()->showPerPage(10),
        ];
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

class HardeningScopedTable extends HardeningPlainTable
{
    public function datasource(): mixed
    {
        return Dish::query()->where('id', '>', 1);
    }
}

class HardeningRulesTable extends HardeningPlainTable
{
    public string $tableName = 'hardening-rules';

    public function actionRules($row): array
    {
        return [
            Rule::rows()->when(fn ($row) => $row->id === 1)->enableEditOnClick(),
            Rule::rows()->when(fn ($row) => $row->id === 1)->showToggleable(),
            Rule::rows()->when(fn ($row) => $row->id === 2)->disableEditOnClick(),
            Rule::rows()->when(fn ($row) => $row->id === 2)->hideToggleable(),
            Rule::editOnClick('name')->when(fn ($row) => $row->id === 4)->disable(),
            Rule::toggleable('in_stock')->when(fn ($row) => $row->id === 4)->hide(),
        ];
    }
}

class HardeningJoinTable extends HardeningRulesTable
{
    public function datasource(): mixed
    {
        return Dish::query()->join('categories', 'categories.id', '=', 'dishes.category_id')->select('dishes.*');
    }
}

class HardeningUnionTable extends HardeningRulesTable
{
    public function datasource(): mixed
    {
        return Dish::query()->where('id', '>', 2)->unionAll(Dish::query()->where('id', '<=', 2));
    }
}

class HardeningQueryTable extends HardeningRulesTable
{
    public function datasource(): mixed
    {
        return DB::table('dishes as d')->join('categories', 'categories.id', '=', 'd.category_id')->select('d.*');
    }
}

class HardeningCollectionTable extends HardeningRulesTable
{
    public function datasource(): mixed
    {
        return Dish::query()->get();
    }

    public function filters(): array
    {
        return [Filter::inputText('name')];
    }
}

class HardeningFormattedKeyTable extends HardeningPlainTable
{
    public function fields(): PowerGridFields
    {
        return parent::fields()->add('id', fn ($row) => 'dish-' . $row->id);
    }
}

class HardeningRelationTable extends HardeningTable
{
    public function datasource(): mixed
    {
        return Dish::query()->where('in_stock', true);
    }

    public function relationSearch(): array
    {
        return ['category' => ['name']];
    }
}

function firstDishName(): string
{
    return Dish::query()->orderBy('id')->value('name');
}

it('keeps the state that is set on the server', function (string $path, mixed $value) {
    Livewire::test(HardeningTable::class)->set($path, $value);
})->with([
    'column'                      => ['columns.1.field', 'stored_at'],
    'checkbox attribute'          => ['checkboxAttribute', 'stored_at'],
    'radio attribute'             => ['radioAttribute', 'stored_at'],
    'enabled filters'             => ['enabledFilters', []],
    'relation search'             => ['relationSearch', []],
    'sort as number'              => ['withSortStringNumber', true],
    'persist prefix'              => ['persistPrefix', 'x'],
    'exported files'              => ['exportedFiles', []],
    'export job'                  => ['exportableJobClass', 'x'],
    'export batch'                => ['batchId', 'x'],
    'export options'              => ['setUp.exportable.fileName', 'x'],
    'soft deletes option'         => ['setUp.header.softDeletes', true],
    'soft deletes option, nested' => ['setUp.header.softDeletes.0', true],
    'included view'               => ['setUp.header.includeViewOnTop', 'x'],
])->throws(CannotUpdateLockedPropertyException::class);

it('keeps the state that is set on the server when the component has its own defaults and hooks', function (string $path, mixed $value) {
    Livewire::test(HardeningPlainTable::class)->set($path, $value);
})->with([
    'loading component'     => ['loadingComponent', 'x'],
    'primary key'           => ['primaryKey', 'name'],
    'primary key alias'     => ['primaryKeyAlias', 'name'],
    'table name'            => ['tableName', 'x'],
    'set up'                => ['setUp', []],
    'set up section'        => ['setUp.footer', ['perPage' => 25]],
    'new set up section'    => ['setUp.header', ['searchInput' => true]],
    'pagination'            => ['setUp.footer.pagination', 'x'],
    'rows per page, nested' => ['setUp.footer.perPage.0', 25],
    'cache'                 => ['setUp.cache.prefix', 'x'],
    'detail section'        => ['setUp.detail', []],
    'detail'                => ['setUp.detail.view', 'x'],
    'soft deletes'          => ['softDeletes', 'withTrashed'],
])->throws(CannotUpdateLockedPropertyException::class);

it('changes the state that belongs to the browser', function (string $path, mixed $value) {
    Livewire::test(HardeningPlainTable::class)->set($path, $value)->assertSet($path, $value);
})->with([
    'rows per page'               => ['setUp.footer.perPage', 25],
    'open row'                    => ['setUp.detail.state.1', true],
    'search'                      => ['search', 'Pastel'],
    'filters'                     => ['filters.input_text.name', 'Pastel'],
    'ticked rows'                 => ['checkboxValues', ['1']],
    'sort direction'              => ['sortDirection', 'desc'],
    'property of the application' => ['note', 'x'],
]);

it('does not call the methods that configure the grid', function (string $method, array $params) {
    Livewire::test(HardeningTable::class)->call($method, ...$params);
})->with([
    ['showCheckBox', ['name']],
    ['showRadioButton', ['name']],
    ['datasource', []],
    ['fillData', []],
    ['prepareToExport', []],
    ['runOnQueue', ['App\\Jobs\\Example', 'csv']],
])->throws(MethodNotFoundException::class);

it('calls a method of the application', function () {
    Livewire::test(HardeningPlainTable::class)->call('renderNote')->assertSet('note', 'rendered');
});

it('opens and closes the detail of a row', function () {
    Livewire::test(HardeningPlainTable::class)
        ->call('toggleDetail', '1')
        ->assertSet('setUp.detail.state.1', true)
        ->call('toggleDetail', '1')
        ->assertSet('setUp.detail.state.1', false);
});

it('applies the filters that the grid declares', function (string $table, string $field, bool $applied) {
    $test = Livewire::test($table)
        ->set('filters', ['input_text' => [$field => 'no-such-value'], 'input_text_options' => [$field => 'is']]);

    expect(str_contains($test->html(), firstDishName()))->toBe(!$applied);
})->with([
    'declared'                 => [HardeningTable::class, 'name', true],
    'not declared'             => [HardeningTable::class, 'stored_at', false],
    'collection, declared'     => [HardeningCollectionTable::class, 'name', true],
    'collection, not declared' => [HardeningCollectionTable::class, 'stored_at', false],
]);

it('applies the field that a dynamic filter is bound to', function () {
    $component = new class () extends HardeningTable {
        public function filters(): array
        {
            return [
                Filter::dynamic('name')
                    ->component('tests::dynamic-select')
                    ->attributes(['class' => '', 'options' => [], 'option-label' => 'name', 'option-value' => 'value', 'placeholder' => '', 'wire:model.live' => 'filters.select.stored_at']),
            ];
        }
    };

    $test = Livewire::test($component::class)->set('filters', ['select' => ['stored_at' => 'no-such-value']]);

    expect($test->html())->not->toContain(firstDishName());
});

it('keeps the datasource and the filters in a relation search', function () {
    // "Carnes" is the category of all these dishes; "Francesinha" is out of stock.
    Livewire::test(HardeningRelationTable::class)
        ->set('search', 'Carnes')
        ->assertSee('Peixada da chef Nábia')
        ->assertSee('Carne Louca')
        ->assertDontSee('Francesinha')
        ->set('filters', ['input_text' => ['name' => 'Louca'], 'input_text_options' => ['name' => 'contains']])
        ->assertSee('Carne Louca')
        ->assertDontSee('Peixada da chef Nábia');
});

it('toggles the columns of the menu', function () {
    $grid = Livewire::test(HardeningTable::class)->call('toggleColumn', 'name')->call('toggleColumn', 'stored_at');

    expect(collect($grid->get('columns'))->mapWithKeys(fn ($column) => [data_get($column, 'field') => data_get($column, 'hidden')])->all())
        ->toMatchArray(['id' => false, 'name' => true, 'stored_at' => true]);
});

it('shows trashed rows when the grid has the option', function (string $table, bool $applied) {
    $dish = Dish::query()->orderBy('id')->first();
    $dish->delete();

    $test = Livewire::test($table)->call('softDeletes', 'withTrashed');

    expect(str_contains($test->html(), $dish->name))->toBe($applied);
})->with([
    'enabled'     => [HardeningTable::class, true],
    'not enabled' => [HardeningPlainTable::class, false],
]);

it('saves the cells that can be edited', function (string $table, int|string $id, string $action, string $field, bool $saved) {
    Livewire::test($table)
        ->call($action, (string) $id, $field, '1')
        ->assertSet('saved', $saved ? [[$field, '1']] : []);
})->with([
    'edit'                         => [HardeningPlainTable::class, 1, 'inputTextChanged', 'name', true],
    'edit without permission'      => [HardeningPlainTable::class, 1, 'inputTextChanged', 'price', false],
    'edit of another column'       => [HardeningPlainTable::class, 1, 'inputTextChanged', 'in_stock', false],
    'edit of a property'           => [HardeningPlainTable::class, 1, 'inputTextChanged', 'tableName', false],
    'edit, no row'                 => [HardeningPlainTable::class, 999999, 'inputTextChanged', 'name', false],
    'edit, row of the grid'        => [HardeningScopedTable::class, 2, 'inputTextChanged', 'name', true],
    'edit, row outside the grid'   => [HardeningScopedTable::class, 1, 'inputTextChanged', 'name', false],
    'edit, formatted key'          => [HardeningFormattedKeyTable::class, 'dish-3', 'inputTextChanged', 'name', true],
    'edit, formatted key, no row'  => [HardeningFormattedKeyTable::class, 'dish-0', 'inputTextChanged', 'name', false],
    'toggle'                       => [HardeningPlainTable::class, 1, 'toggleableChanged', 'in_stock', true],
    'toggle without permission'    => [HardeningPlainTable::class, 1, 'toggleableChanged', 'calories', false],
    'toggle of another column'     => [HardeningPlainTable::class, 1, 'toggleableChanged', 'price', false],
    'toggle, row outside the grid' => [HardeningScopedTable::class, 1, 'toggleableChanged', 'in_stock', false],
    'edit, rule allows'            => [HardeningRulesTable::class, 1, 'inputTextChanged', 'price', true],
    'edit, rule denies'            => [HardeningRulesTable::class, 2, 'inputTextChanged', 'name', false],
    'edit, no rule'                => [HardeningRulesTable::class, 3, 'inputTextChanged', 'name', true],
    'edit, column rule denies'     => [HardeningRulesTable::class, 4, 'inputTextChanged', 'name', false],
    'toggle, rule allows'          => [HardeningRulesTable::class, 1, 'toggleableChanged', 'calories', true],
    'toggle, rule denies'          => [HardeningRulesTable::class, 2, 'toggleableChanged', 'in_stock', false],
    'toggle, column rule denies'   => [HardeningRulesTable::class, 4, 'toggleableChanged', 'in_stock', false],
]);

it('reads the row of every datasource', function (string $table) {
    Livewire::test($table)
        ->call('inputTextChanged', '1', 'price', '1')
        ->call('inputTextChanged', '2', 'name', '1')
        ->call('inputTextChanged', '3', 'name', '1')
        ->call('inputTextChanged', '999999', 'name', '1')
        ->assertSet('saved', [['price', '1'], ['name', '1']]);
})->with([
    'join'          => HardeningJoinTable::class,
    'union'         => HardeningUnionTable::class,
    'query builder' => HardeningQueryTable::class,
    'collection'    => HardeningCollectionTable::class,
]);

it('renders the fields of the header', function () {
    $grid = Livewire::test(HardeningPlainTable::class)
        ->call('addEnabledFilters', "chef's", 'Chef')
        ->assertSeeHtml('clearFilter(\'chef\u0027s\')');

    $grid->set('multiSort', true)->set('sortArray', ['name' => 'asc'])->assertSeeHtml("sortBy('name')");
});

it('sorts in the directions that SQL has', function (mixed $direction, string $expected) {
    expect(Sql::sanitizeSortDirection($direction))->toBe($expected);
})->with([
    ['asc', 'asc'],
    ['DESC', 'desc'],
    [' desc ', 'desc'],
    ['x', 'asc'],
    [null, 'asc'],
    [['desc'], 'asc'],
]);

it('sorts as number only by table and column', function () {
    expect(Sql::getSortFieldType('dishes.name'))->toBeString()
        ->and(Sql::getSortFieldType('name'))->toBeNull()
        ->and(Sql::getSortFieldType('dishes.name.x'))->toBeNull()
        ->and(Sql::getSortFieldType('dishes x.name'))->toBeNull();
});

it('downloads the files that the grid exported', function () {
    File::put(storage_path('hardening-1.csv'), 'a');
    File::put(storage_path('hardening-2.csv'), 'b');

    $grid = fn () => Livewire::test(HardeningTable::class, ['files' => ['hardening-1.csv', 'missing.csv']]);

    $grid()->call('downloadExport', 'hardening-1.csv')->assertFileDownloaded('hardening-1.csv');
    $grid()->call('downloadExport', 'hardening-2.csv')->assertForbidden();
    $grid()->call('downloadExport', 'missing.csv')->assertForbidden();

    File::delete([storage_path('hardening-1.csv'), storage_path('hardening-2.csv')]);
});

it('names the export file', function (string $name, string $expected) {
    expect((new Export())->fileName($name)->fileName)->toBe($expected);
})->with([
    ['report', 'report'],
    ['folder/report', 'report'],
    ['folder\\report', 'report'],
]);

it('exports numbers and text', function (mixed $value, string $exported) {
    $column = Column::make('Name', 'name');

    $data = (new Export())->prepare(collect([(object) ['name' => $value]]), [$column]);

    expect($data['rows'][0]['Name'])->toBe($exported);
})->with([
    ['Pastel', 'Pastel'],
    [-5, '-5'],
    ['-', '-'],
    ['-5', '-5'],
    ['+5.50', '+5.50'],
    ['-1.234,56', '-1.234,56'],
    ['-10%', '-10%'],
    ['=1+1', "'=1+1"],
    ['+A1', "'+A1"],
    [' @A1', "' @A1"],
    ['-1+A1', "'-1+A1"],
]);

it('keeps the state in the cache for each user', function () {
    config()->set('livewire-powergrid.persist_driver', 'cache');
    config()->set('livewire-powergrid.persist_driver_store', 'array');

    $component = new class () extends HardeningTable {
        public function setUp(): array
        {
            $this->persist(['sorting']);

            return parent::setUp();
        }
    };

    $user = fn (int $id) => tap(new User(), fn (User $user) => $user->forceFill(['id' => $id]));

    Livewire::actingAs($user(1))->test($component::class)->call('sortBy', 'name');

    expect(Livewire::actingAs($user(1))->test($component::class)->get('sortField'))->toBe('name')
        ->and(Livewire::actingAs($user(2))->test($component::class)->get('sortField'))->toBe('id');
});
