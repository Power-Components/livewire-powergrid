<?php

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB, Schema};
use Livewire\Livewire;
use PowerComponents\LivewirePowerGrid\{Column, PowerGridComponent, PowerGridFields};
use PowerComponents\LivewirePowerGrid\Components\SetUp\Exportable;
use PowerComponents\LivewirePowerGrid\Facades\{Filter, PowerGrid, Rule};

class SelectItem extends Model
{
    public $timestamps = false;
}

beforeEach(function () {
    Schema::dropIfExists('select_items');
    Schema::create('select_items', function (Blueprint $table) {
        $table->id();
        $table->string('name');
    });

    DB::table('select_items')->insert(collect(range(1, 12))->map(fn ($i) => ['name' => ($i <= 5 ? 'apple ' : 'pear ').$i])->all());
});

function selectAllTable(?Closure $rules = null, bool $hidePears = false, string $recordCount = 'full', ?Closure $datasource = null, ?Closure $transformQuery = null): string
{
    $component = new class() extends PowerGridComponent
    {
        public string $tableName = 'select-all-table';

        public static ?Closure $rules = null;

        public static bool $hidePears = false;

        public static string $recordCount = 'full';

        public static ?Closure $datasource = null;

        public static ?Closure $transformQuery = null;

        /** @var array<string, mixed> */
        public array $bulk = [];

        public function setUp(): array
        {
            $this->showCheckBox();

            return [
                PowerGrid::filterBuilder(),
                PowerGrid::exportable('items')->type(Exportable::TYPE_CSV),
                PowerGrid::footer()->showPerPage(5)->showRecordCount(self::$recordCount),
            ];
        }

        public function datasource()
        {
            return self::$datasource ? (self::$datasource)() : DB::table('select_items');
        }

        public function transformQuery(mixed $query): mixed
        {
            return self::$transformQuery ? (self::$transformQuery)($query) : $query;
        }

        public function fields(): PowerGridFields
        {
            return PowerGrid::fields()->add('id')->add('name');
        }

        public function columns(): array
        {
            $name = Column::make('Name', 'name')->searchable();

            if (self::$hidePears) {
                $name->rawQueries[] = ['method' => 'whereRaw', 'sql' => 'name like ?', 'bindings' => ['apple%']];
            }

            return [Column::make('Id', 'id'), $name];
        }

        public function filters(): array
        {
            return [Filter::inputText('name', 'name')];
        }

        public function actionRules($row): array
        {
            return self::$rules ? (self::$rules)($row) : [];
        }

        public function runBulk(): void
        {
            $this->bulk = [
                'keys' => $this->selectedKeys(),
                'query' => $this->selectedRecordsQuery()?->count(),
            ];
        }
    };

    $component::$rules = $rules;
    $component::$hidePears = $hidePears;
    $component::$recordCount = $recordCount;
    $component::$datasource = $datasource;
    $component::$transformQuery = $transformQuery;

    return $component::class;
}

it('offers to select every record when there is more than one page', function () {
    Livewire::test(selectAllTable())
        ->assertSee('Select all 12 records')
        ->assertSeeHtml('wire:click="selectAllRecords"');
});

it('does not offer it when everything fits on one page', function () {
    DB::table('select_items')->where('id', '>', 3)->delete();

    Livewire::test(selectAllTable())
        ->assertDontSeeHtml('wire:click="selectAllRecords"');
});

it('selects every record the search matches, on every page', function () {
    $test = Livewire::test(selectAllTable())
        ->set('search', 'pear')
        ->set('checkboxValues', ['6', '7', '8', '9', '10'])
        ->call('selectAllRecords')
        ->assertSee('All 7 records are selected.');

    expect($test->instance()->allRecordsSelected())->toBeTrue()
        ->and($test->instance()->selectedKeys())->toBe(['6', '7', '8', '9', '10', '11', '12'])
        ->and($test->instance()->selectedRecordsQuery()->count())->toBe(7);
});

it('returns only the ticked rows when not everything is selected', function () {
    $test = Livewire::test(selectAllTable())->set('checkboxValues', ['2', '4']);

    expect($test->instance()->selectedKeys())->toBe(['2', '4'])
        ->and($test->instance()->selectedRecordsQuery()->pluck('id')->all())->toBe([2, 4]);
});

it('drops the selection when the search changes', function () {
    $test = Livewire::test(selectAllTable())
        ->call('selectAllRecords')
        ->set('search', 'apple');

    expect($test->instance()->allRecordsSelected())->toBeFalse()
        ->and($test->get('selectedAllRecords'))->toBeFalse();
});

it('ignores a selectedAllRecords flag set by the client', function () {
    $test = Livewire::test(selectAllTable())->set('selectedAllRecords', true);

    expect($test->instance()->allRecordsSelected())->toBeFalse()
        ->and($test->instance()->selectedKeys())->toBe([]);
});

it('clears everything with clearSelection()', function () {
    $test = Livewire::test(selectAllTable())
        ->set('checkboxValues', ['1', '2'])
        ->call('selectAllRecords')
        ->call('clearSelection');

    expect($test->get('selectedAllRecords'))->toBeFalse()
        ->and($test->get('checkboxValues'))->toBe([])
        ->and($test->instance()->selectedKeys())->toBe([]);
});

it('ticks the rows of the next page while every record is selected', function () {
    $test = Livewire::test(selectAllTable())
        ->call('selectAllRecords')
        ->call('gotoPage', 2);

    expect($test->get('checkboxValues'))->toContain('6', '10');
});

it('ticks the new rows when the rows per page change while every record is selected', function () {
    $test = Livewire::test(selectAllTable())
        ->set('checkboxValues', ['1', '2', '3', '4', '5'])
        ->call('selectAllRecords')
        ->set('setUp.footer.perPage', 10);

    expect($test->get('checkboxValues'))->toBe(array_map(strval(...), range(1, 10)))
        ->and($test->instance()->allRecordsSelected())->toBeTrue();
});

it('selects every row of a collection datasource', function () {
    $component = new class() extends PowerGridComponent
    {
        public string $tableName = 'select-all-collection';

        public function setUp(): array
        {
            $this->showCheckBox();

            return [PowerGrid::footer()->showPerPage(2)];
        }

        public function datasource()
        {
            return collect([['id' => 1, 'name' => 'a'], ['id' => 2, 'name' => 'b'], ['id' => 3, 'name' => 'c']]);
        }

        public function fields(): PowerGridFields
        {
            return PowerGrid::fields()->add('id')->add('name');
        }

        public function columns(): array
        {
            return [Column::make('Name', 'name')];
        }
    };

    $test = Livewire::test($component::class)->call('selectAllRecords');

    expect($test->instance()->selectedRecordsQuery())->toBeNull()
        ->and($test->instance()->selectedKeys())->toBe(['1', '2', '3']);
});

it('leaves out the rows whose checkbox a rule hides or disables', function () {
    $test = Livewire::test(selectAllTable(fn () => [
        Rule::checkbox()->when(fn ($row) => $row->id === 7)->disable(),
        Rule::checkbox()->when(fn ($row) => $row->id === 8)->hide(),
        Rule::rows()->when(fn ($row) => $row->id === 9)->setAttribute('class', 'pg-painted'),
    ]))
        ->call('selectAllRecords')
        ->assertSee('All 10 records are selected.')
        ->call('runBulk');

    expect($test->get('selectedAllCount'))->toBe(10)
        ->and($test->get('bulk'))->toBe([
            'keys' => ['1', '2', '3', '4', '5', '6', '9', '10', '11', '12'],
            'query' => 10,
        ]);
});

it('exports every selected row except the blocked ones', function () {
    $download = Livewire::test(selectAllTable(fn () => [
        Rule::checkbox()->when(fn ($row) => $row->id === 7)->disable(),
    ]))
        ->call('selectAllRecords')
        ->call('exportToCsv', true);

    $csv = base64_decode(data_get($download->effects, 'download.content'));

    expect($csv)->toContain('apple 1', 'pear 6', 'pear 12')
        ->not->toContain('pear 7');
});

it('drops the selection when the Filter Builder conditions change', function () {
    $conditions = ['match' => 'and', 'rows' => [['column' => 'name', 'operator' => 'contains', 'value' => 'apple']]];

    $test = Livewire::test(selectAllTable())
        ->call('applyFilterBuilder', $conditions)
        ->call('selectAllRecords')
        ->call('runBulk');

    expect($test->get('bulk.query'))->toBe(5);

    $test->call('resetFilterBuilder')->call('runBulk');

    expect($test->get('bulk'))->toBe(['keys' => [], 'query' => 0])
        ->and($test->get('selectedAllRecords'))->toBeFalse();
});

it('respects the raw conditions of the columns', function () {
    $test = Livewire::test(selectAllTable(hidePears: true))
        ->call('selectAllRecords')
        ->call('runBulk');

    expect($test->get('bulk'))->toBe(['keys' => ['1', '2', '3', '4', '5'], 'query' => 5]);
});

it('leaves out blocked rows of a collection datasource', function () {
    $component = new class() extends PowerGridComponent
    {
        public string $tableName = 'select-all-collection-rules';

        public function setUp(): array
        {
            $this->showCheckBox();

            return [PowerGrid::footer()->showPerPage(2)];
        }

        public function datasource()
        {
            return collect([['id' => 1, 'name' => 'a'], ['id' => 2, 'name' => 'b'], ['id' => 3, 'name' => 'c']]);
        }

        public function fields(): PowerGridFields
        {
            return PowerGrid::fields()->add('id')->add('name');
        }

        public function columns(): array
        {
            return [Column::make('Name', 'name')];
        }

        public function actionRules($row): array
        {
            return [Rule::checkbox()->when(fn ($row) => data_get($row, 'id') === 2)->disable()];
        }
    };

    $test = Livewire::test($component::class)->call('selectAllRecords');

    expect($test->instance()->selectedKeys())->toBe(['1', '3'])
        ->and($test->get('selectedAllCount'))->toBe(2);
});

it('leaves out the ticked rows the search no longer matches', function () {
    $test = Livewire::test(selectAllTable())
        ->set('checkboxValues', ['1', '2', '6'])
        ->set('search', 'pear');

    expect($test->instance()->selectedKeys())->toBe(['6'])
        ->and($test->instance()->selectedRecordsQuery()->pluck('id')->all())->toBe([6])
        ->and($test->get('checkboxValues'))->toBe(['1', '2', '6']);
});

it('offers it with simple pagination only while there is another page', function () {
    Livewire::test(selectAllTable(recordCount: 'min'))
        ->assertSeeHtml('wire:click="selectAllRecords"')
        ->call('gotoPage', 3)
        ->assertSeeHtml('wire:click="selectAllRecords"');

    DB::table('select_items')->where('id', '>', 5)->delete();

    Livewire::test(selectAllTable(recordCount: 'min'))
        ->assertDontSeeHtml('wire:click="selectAllRecords"');
});

it('acts only on the selected rows when the datasource has a loose orWhere()', function (Closure $datasource) {
    $test = Livewire::test(selectAllTable(
        rules: fn () => [Rule::checkbox()->when(fn ($row) => $row->id === 2)->disable()],
        datasource: $datasource,
    ))->set('checkboxValues', ['6', '7']);

    expect($test->instance()->selectedRecordsQuery()->pluck('id')->all())->toBe([6]);

    $test->call('selectAllRecords')->call('runBulk');

    expect($test->get('selectedAllCount'))->toBe(2)
        ->and($test->get('bulk'))->toBe(['keys' => ['1', '6'], 'query' => 2]);

    $test->call('clearSelection')->set('checkboxValues', ['6'])->instance()->selectedRecordsQuery()->delete();

    expect(DB::table('select_items')->pluck('id')->all())->toBe([1, 2, 3, 4, 5, 7, 8, 9, 10, 11, 12]);
})->with([
    'query builder' => [fn () => DB::table('select_items')->where('id', 1)->orWhere('id', 2)->orWhere('id', 6)],
    'Eloquent' => [fn () => SelectItem::query()->where('id', 1)->orWhere('id', 2)->orWhere('id', 6)],
]);

it('acts only on the selected rows when the datasource has a HAVING', function (Closure $datasource) {
    $test = Livewire::test(selectAllTable(datasource: $datasource))->set('checkboxValues', ['3', '11']);

    expect($test->instance()->selectedRecordsQuery()->pluck('id')->all())->toBe([11]);

    $test->instance()->selectedRecordsQuery()->update(['name' => 'ticked']);

    expect(DB::table('select_items')->where('name', 'ticked')->pluck('id')->all())->toBe([11]);

    $test->call('selectAllRecords');

    expect($test->get('selectedAllCount'))->toBe(2)
        ->and($test->instance()->selectedKeys())->toBe(['11', '12']);

    $test->instance()->selectedRecordsQuery()->delete();

    expect(DB::table('select_items')->pluck('id')->all())->toBe(range(1, 10));
})->with([
    'query builder' => [fn () => DB::table('select_items')->select('id', 'name')->groupBy('id', 'name')->havingRaw('id > 10')],
    'Eloquent, with a bound value' => [fn () => SelectItem::query()->select('id', 'name')->groupBy('id', 'name')->having('id', '>', 10)],
]);

it('selects the groups on the screen when their key is an aggregate', function () {
    $test = Livewire::test(selectAllTable(datasource: fn () => DB::table('select_items')
        ->selectRaw('min(id) as id, substr(name, 1, 4) as name, count(*) as total')
        ->groupByRaw('substr(name, 1, 4)')
        ->havingRaw('count(*) > ?', [4])));

    $totals = fn () => $test->instance()->selectedRecordsQuery()->get()->pluck('total', 'id')->all();

    $test->call('selectAllRecords');
    expect($totals())->toEqual([1 => 5, 6 => 7]);

    $test->call('clearSelection')->set('checkboxValues', ['6']);
    expect($totals())->toEqual([6 => 7])
        ->and(fn () => DB::transaction(fn () => $test->instance()->selectedRecordsQuery()->delete()))->toThrow(QueryException::class)
        ->and(DB::table('select_items')->count())->toBe(12);
});

it('selects the rows on the screen when transformQuery() has a loose orWhere()', function () {
    $test = Livewire::test(selectAllTable(transformQuery: fn ($query) => $query->where('id', '<', 3)->orWhere('id', 6)))
        ->set('search', 'pear')
        ->call('selectAllRecords');

    $shown = collect($test->instance()->records->items())->pluck('id')->all();

    expect($shown)->toBe([6])
        ->and($test->instance()->selectedRecordsQuery()->pluck('id')->all())->toBe($shown);

    $test->set('search', '')->set('checkboxValues', ['1']);

    expect($test->instance()->selectedRecordsQuery()->pluck('id')->all())->toBe([1]);
});

it('selects only the rows the search finds when the datasource has a loose orWhere()', function () {
    $test = Livewire::test(selectAllTable(datasource: fn () => DB::table('select_items')->where('id', '<', 3)->orWhere('id', 6)))
        ->set('search', 'pear')
        ->call('selectAllRecords');

    expect($test->instance()->selectedRecordsQuery()->pluck('id')->all())->toBe([6]);
});

it('selects and deletes rows of every part of a UNION', function (Closure $datasource) {
    $test = Livewire::test(selectAllTable(datasource: $datasource))->set('checkboxValues', ['2', '3', '6']);
    $selected = fn () => $test->instance()->selectedRecordsQuery()->orderBy('id')->pluck('id')->all();

    expect($selected())->toBe([2, 6]);

    $test->set('search', 'pear')->call('selectAllRecords');

    expect($selected())->toBe([6, 7])
        ->and($test->instance()->selectedRecordsQuery()->delete())->toBe(2)
        ->and(DB::table('select_items')->orderBy('id')->pluck('id')->all())->toBe([1, 2, 3, 4, 5, 8, 9, 10, 11, 12]);
})->with([
    'query builder' => [fn () => DB::table('select_items')->whereIn('id', [1, 2])->union(DB::table('select_items')->whereIn('id', [6, 7]))],
    'Eloquent' => [fn () => SelectItem::query()->whereIn('id', [1, 2])->union(SelectItem::query()->whereIn('id', [6, 7]))],
]);

it('leaves out the records an unless() rule blocks', function () {
    Livewire::test(selectAllTable(rules: fn () => [
        Rule::checkbox()->unless(fn ($row) => $row->id !== 7)->disable(),
        Rule::checkbox()->unless(fn ($row) => $row->id !== 8)->hide(),
    ]))
        ->call('selectAllRecords')
        ->assertSet('selectedAllCount', 10)
        ->call('runBulk')
        ->assertSet('bulk', ['keys' => ['1', '2', '3', '4', '5', '6', '9', '10', '11', '12'], 'query' => 10]);
});
