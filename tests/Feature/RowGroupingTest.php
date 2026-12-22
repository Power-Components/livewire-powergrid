<?php

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB, Schema};
use Livewire\Livewire;
use PowerComponents\LivewirePowerGrid\{Column, PowerGridComponent, PowerGridFields};
use PowerComponents\LivewirePowerGrid\Facades\PowerGrid;

beforeEach(function () {
    Schema::dropIfExists('group_items');
    Schema::create('group_items', function (Blueprint $table) {
        $table->id();
        $table->string('name');
        $table->string('kind')->nullable();
    });

    DB::table('group_items')->insert([
        ['name' => 'Banana', 'kind' => 'Fruit'],
        ['name' => 'Carrot', 'kind' => 'Vegetable'],
        ['name' => 'Apple', 'kind' => 'Fruit'],
        ['name' => 'Leek', 'kind' => 'Vegetable'],
        ['name' => 'Salt', 'kind' => null],
    ]);
});

function groupingTable(mixed $datasource = null): string
{
    $component = new class() extends PowerGridComponent
    {
        public string $tableName = 'grouping-table';

        public string $groupBy = 'kind';

        public static mixed $source = null;

        public function datasource()
        {
            return self::$source ?? DB::table('group_items');
        }

        public function fields(): PowerGridFields
        {
            return PowerGrid::fields()->add('id')->add('name')->add('kind');
        }

        public function columns(): array
        {
            return [
                Column::make('Name', 'name')->sortable(),
                Column::make('Kind', 'kind')->sortable(),
            ];
        }
    };

    $component::$source = $datasource;

    return $component::class;
}

it('sorts by the group first and puts a header above each group', function () {
    Livewire::test(groupingTable(), ['sortField' => 'name'])
        ->assertSeeInOrder([
            '—', 'Salt',
            'Kind:', 'Fruit', 'Apple', 'Banana',
            'Vegetable', 'Carrot', 'Leek',
        ]);
});

it('orders the groups descending', function () {
    Livewire::test(groupingTable(), ['groupDirection' => 'desc'])
        ->assertSeeInOrder(['Vegetable', 'Carrot', 'Fruit', 'Banana', 'Salt']);
});

it('lets each group collapse its rows', function () {
    $html = Livewire::test(groupingTable())->html();

    $fruit = md5('Fruit');

    expect($html)->toContain('x-data="{ collapsed: {} }"')
        ->and(substr_count($html, "x-show=\"!collapsed['{$fruit}']\""))->toBe(2)
        ->and($html)->toContain("x-on:click=\"collapsed['{$fruit}'] = !collapsed['{$fruit}']\"");
});

it('ignores a groupBy that is not a column', function () {
    Livewire::test(groupingTable(), ['groupBy' => 'password'])
        ->assertDontSeeHtml('data-pg-group')
        ->assertSeeInOrder(['Banana', 'Carrot', 'Apple']);
});

it('groups collection datasources too', function () {
    Livewire::test(groupingTable(collect([
        ['id' => 1, 'name' => 'Pear', 'kind' => 'Fruit'],
        ['id' => 2, 'name' => 'Kale', 'kind' => 'Vegetable'],
        ['id' => 3, 'name' => 'Fig', 'kind' => 'Fruit'],
    ])))
        ->assertSeeInOrder(['Fruit', 'Pear', 'Fig', 'Vegetable', 'Kale']);
});

it('renders no group rows without groupBy', function () {
    Livewire::test(groupingTable(), ['groupBy' => ''])
        ->assertDontSeeHtml('data-pg-group')
        ->assertDontSeeHtml('collapsed');
});
