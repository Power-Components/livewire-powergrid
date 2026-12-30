<?php

// Grouping, selection, export and edits of a grid.

use Illuminate\Support\Collection;
use Laravel\Scout\{Builder as ScoutBuilder, Searchable};
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;
use PowerComponents\LivewirePowerGrid\{Column, PowerGridComponent, PowerGridFields};
use PowerComponents\LivewirePowerGrid\Facades\{PowerGrid, Rule};
use PowerComponents\LivewirePowerGrid\Plugins\Editable\EditablePlugin;
use PowerComponents\LivewirePowerGrid\Plugins\Export\Contracts\ExportInterface;
use PowerComponents\LivewirePowerGrid\Plugins\Export\Export;
use PowerComponents\LivewirePowerGrid\Plugins\Toggleable\ToggleablePlugin;
use PowerComponents\LivewirePowerGrid\Tests\Concerns\Models\{Category, Dish};
use PowerComponents\Turbine\Components\SetUp\Exportable;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

uses()->group('security');

class GroupHiddenTable extends PowerGridComponent
{
    public string $tableName = 'group-hidden';

    public function datasource(): mixed
    {
        return Dish::query();
    }

    public function setUp(): array
    {
        return [PowerGrid::footer()->showPerPage(50)];
    }

    public function fields(): PowerGridFields
    {
        return PowerGrid::fields()->add('id')->add('name');
    }

    public function columns(): array
    {
        return [Column::make('Id', 'id'), Column::make('Name', 'name'), Column::make('Stored at', 'stored_at')->hidden()];
    }
}

it('groups by the columns of the grid', function () {
    Dish::query()->update(['stored_at' => 'shelf-value']);
    $test = Livewire::test(GroupHiddenTable::class)->set('groupBy', 'stored_at')->call('$refresh');
    expect($test->instance()->groupingActive())->toBeFalse()
        ->and($test->html())->not->toContain('shelf-value');
});

it('groups by a visible column', function () {
    $test = Livewire::test(GroupHiddenTable::class)->set('groupBy', 'name')->call('$refresh');
    expect($test->instance()->groupingActive())->toBeTrue();
});

class OwnDefaultsTable extends GroupHiddenTable
{
    public string $tableName = 'own-defaults';

    public string $primaryKey = 'id';

    public string $checkboxAttribute = 'id';

    public string $radioAttribute = 'id';

    public string $softDeletes = '';

    public string $persistPrefix = '';

    public array $exportState = [];

    public string $note = '';

    public function updatingPrimaryKey(): void {}

    public function updatedSetUp(): void {}
}

it('sets the state of the grid on the server', function (string $table, string $path, mixed $value) {
    Livewire::test($table)->set($path, $value);
})->with([
    'defaults of the package' => [GroupHiddenTable::class],
    'defaults of the component' => [OwnDefaultsTable::class],
])->with([
    'primary key' => ['primaryKey', 'name'],
    'checkbox attribute' => ['checkboxAttribute', 'name'],
    'radio attribute' => ['radioAttribute', 'name'],
    'soft deletes' => ['softDeletes', 'withTrashed'],
    'persist prefix' => ['persistPrefix', 'x'],
    'export state' => ['exportState', ['progress' => 1]],
    'export state, nested' => ['exportState.progress', 1],
    'table' => ['currentTable', 'x'],
    'pagination' => ['paginateRaw', true],
])->throws(CannotUpdateLockedPropertyException::class);

it('changes the state that belongs to the browser', function (string $path, mixed $value) {
    Livewire::test(OwnDefaultsTable::class)->set($path, $value)->assertSet($path, $value);
})->with([
    'rows per page' => ['setUp.footer.perPage', 25],
    'search' => ['search', 'Pastel'],
    'ticked rows' => ['checkboxValues', ['1']],
    'sort direction' => ['sortDirection', 'desc'],
    'group' => ['groupBy', 'name'],
    'open details' => ['openedDetailIds', ['1' => true]],
    'property of the application' => ['note', 'x'],
]);

it('keeps the rows per page among the options', function () {
    Livewire::test(OwnDefaultsTable::class)->set('setUp.footer.perPage', 7)->assertSet('setUp.footer.perPage', 50);
});

class CheckboxRuleTable extends PowerGridComponent
{
    public string $tableName = 'checkbox-rule';

    public function datasource(): mixed
    {
        return Dish::query();
    }

    public function setUp(): array
    {
        $this->showCheckBox();

        return [PowerGrid::exportable('selected'), PowerGrid::footer()->showPerPage(50)];
    }

    public function fields(): PowerGridFields
    {
        return PowerGrid::fields()->add('id')->add('name');
    }

    public function columns(): array
    {
        return [Column::make('Id', 'id'), Column::make('Name', 'name')];
    }

    public function actionRules($row): array
    {
        return [Rule::checkbox()->when(fn ($r) => (int) data_get($r, 'id') === 1)->disable()];
    }
}

it('selects the rows that have a checkbox', function () {
    $ticked = Livewire::test(CheckboxRuleTable::class)->set('checkboxValues', ['1', '2']);
    expect($ticked->instance()->selectedKeys())->toContain('2')
        ->and($ticked->instance()->selectedKeys())->not->toContain('1');

    $all = Livewire::test(CheckboxRuleTable::class)->call('selectAllRecords');
    expect($all->instance()->selectedKeys())->not->toContain('1');
});

class CheckboxRuleCollectionTable extends CheckboxRuleTable
{
    public string $tableName = 'checkbox-rule-collection';

    public function datasource(): mixed
    {
        return Dish::query()->get();
    }
}

class KeepsRowsExport extends Export implements ExportInterface
{
    public static ?Collection $rows = null;

    public function download(array $exportOptions): BinaryFileResponse
    {
        self::$rows = collect($this->data);

        return response()->download(__FILE__);
    }

    public function store(array $exportOptions): void {}

    public function build(Exportable|array $exportOptions): void {}
}

it('exports the selected rows', function (string $table, array $ticked, ?array $exported) {
    KeepsRowsExport::$rows = null;
    config(['livewire-powergrid.exportable.default' => 'test', 'livewire-powergrid.exportable.test' => ['csv' => KeepsRowsExport::class]]);

    Livewire::test($table)->set('checkboxValues', $ticked)->call('exportToCsv', true);

    expect(KeepsRowsExport::$rows?->map(fn ($row) => (int) data_get($row, 'id'))->values()->all())->toBe($exported);
})->with([
    'model' => [CheckboxRuleTable::class],
    'collection' => [CheckboxRuleCollectionTable::class],
])->with([
    'two rows, one without checkbox' => [['1', '2'], [2]],
    'only the one without checkbox' => [['1'], null],
]);

class ScoutScopeDish extends Dish
{
    use Searchable;

    public function searchableAs(): string
    {
        return 'dishes_index';
    }

    public function toSearchableArray(): array
    {
        return ['id' => $this->id, 'name' => $this->name, 'category_id' => $this->category_id];
    }
}

class ScoutScopeTable extends PowerGridComponent
{
    public string $tableName = 'scout-scope';

    public array $name = [];

    public array $captured = [];

    public function onPluginUpdated(string $plugin, string $event, array $params): void
    {
        $this->captured[] = $params;
    }

    public function datasource(): mixed
    {
        return ScoutScopeDish::search('')->where('category_id', 1);
    }

    public function setUp(): array
    {
        return [PowerGrid::footer()->showPerPage(50)];
    }

    public function fields(): PowerGridFields
    {
        return PowerGrid::fields()->add('id')->add('name')->add('in_stock');
    }

    public function columns(): array
    {
        return [
            Column::add()->title('Name')->field('name')->editOnClick(),
            Column::add()->title('In stock')->field('in_stock')->toggleable(),
        ];
    }
}

class RelationScopeTable extends ScoutScopeTable
{
    public string $tableName = 'relation-scope';

    public function datasource(): mixed
    {
        return Category::query()->findOrFail(1)->dishes();
    }
}

beforeEach(fn () => PowerGrid::plugins([EditablePlugin::class, ToggleablePlugin::class]));

dataset('scoped tables', [
    'Scout, collection engine' => [ScoutScopeTable::class, 'collection'],
    'Scout, database engine' => [ScoutScopeTable::class, 'database'],
    'relation' => [RelationScopeTable::class, null],
]);

dataset('edit actions', [
    'edit on click' => ['editable', 'inputTextChanged', 'name', 'New value'],
    'toggle' => ['toggleable', 'toggleableChanged', 'in_stock', '1'],
]);

it('edits only the rows of the grid', function (string $table, ?string $driver, string $plugin, string $action, string $field, string $value) {
    config(['scout.driver' => $driver]);
    $id = Dish::query()->where('category_id', '!=', 1)->orderBy('id')->value('id');
    $component = new $table();
    $component->columns = $component->columns();
    $component->resolvePlugins();

    $component->getPlugins()[$plugin]->$action($field, $id, $value);

    expect($component->captured)->toBeEmpty()
        ->and($component->name)->toBe([]);
})->with('scoped tables')->with('edit actions');

it('edits a row of the grid', function (string $table, ?string $driver, string $plugin, string $action, string $field, string $value) {
    config(['scout.driver' => $driver]);
    $id = Dish::query()->where('category_id', 1)->orderBy('id')->value('id');
    $component = new $table();
    $component->columns = $component->columns();
    $component->resolvePlugins();

    $component->getPlugins()[$plugin]->$action($field, $id, $value);

    expect($component->captured)->toHaveCount(1);
})->with('scoped tables')->with('edit actions');

it('finds a row of a search', function () {
    $query = new class(new ScoutScopeDish(), '') extends ScoutBuilder
    {
        public $wheres = ['id' => 1];

        public function get()
        {
            return Dish::query()->whereKey(collect($this->wheres)->map(fn ($where) => data_get($where, 'value', $where))->last())->get();
        }
    };
    $plugin = new EditablePlugin(Livewire::test(ScoutScopeTable::class)->instance());
    $find = fn (string $id) => (fn () => $this->scopedScoutRecord($query, $id))->call($plugin);

    expect($find('1')?->id)->toBe(1)
        ->and($find('2'))->toBeNull();
});

class OwnKeyTable extends GroupHiddenTable
{
    public string $tableName = 'own-key';

    public string $primaryKey = 'calories';

    public function datasource(): mixed
    {
        return Dish::query()->where('category_id', 1);
    }

    public function columns(): array
    {
        return [Column::make('Name', 'name')->editableAsText()];
    }
}

it('saves the row that was edited', function () {
    $dish = Dish::query()->where('category_id', 1)->firstOrFail();
    $other = Dish::query()->where('category_id', '!=', 1)->firstOrFail();
    Dish::query()->update(['calories' => 0]);
    $dish->update(['calories' => $other->id]);

    Livewire::test(OwnKeyTable::class)->call('inlineEdit', 'name', (string) $other->id, 'New name');

    expect(Dish::query()->where('name', 'New name')->pluck('id')->all())->toBe([$dish->id]);
});
