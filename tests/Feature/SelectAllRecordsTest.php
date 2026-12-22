<?php

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB, Schema};
use Livewire\Livewire;
use PowerComponents\LivewirePowerGrid\{Column, PowerGridComponent, PowerGridFields};
use PowerComponents\LivewirePowerGrid\Facades\PowerGrid;

beforeEach(function () {
    Schema::dropIfExists('select_items');
    Schema::create('select_items', function (Blueprint $table) {
        $table->id();
        $table->string('name');
    });

    DB::table('select_items')->insert(collect(range(1, 12))->map(fn ($i) => ['name' => ($i <= 5 ? 'apple ' : 'pear ').$i])->all());
});

function selectAllTable(): string
{
    $component = new class() extends PowerGridComponent
    {
        public string $tableName = 'select-all-table';

        public function setUp(): array
        {
            $this->showCheckBox();

            return [PowerGrid::footer()->showPerPage(5)->showRecordCount()];
        }

        public function datasource()
        {
            return DB::table('select_items');
        }

        public function fields(): PowerGridFields
        {
            return PowerGrid::fields()->add('id')->add('name');
        }

        public function columns(): array
        {
            return [Column::make('Id', 'id'), Column::make('Name', 'name')->searchable()];
        }
    };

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
