<?php

use Illuminate\Http\Request;
use Livewire\Livewire;
use PowerComponents\LivewirePowerGrid\Facades\PowerGrid;
use PowerComponents\LivewirePowerGrid\{PowerGridComponent, PowerGridFields, TurbineTable};
use PowerComponents\Turbine\{Column, Fields, GridDefinition, Turbine};
use PowerComponents\Turbine\Contracts\GridSchema;

class SharedDishesGrid extends GridDefinition
{
    public function datasource(): mixed
    {
        return collect([
            ['id' => 1, 'name' => 'Pastel'],
            ['id' => 2, 'name' => 'Francesinha'],
            ['id' => 3, 'name' => 'Peixada'],
        ]);
    }

    public function fields(): Fields
    {
        return Fields::make()->add('id')->add('name');
    }

    public function columns(): array
    {
        return [
            Column::make('Id', 'id'),
            Column::make('Name', 'name')->searchable(),
        ];
    }

    public function setUp(): array
    {
        return [
            Turbine::footer()->showPerPage(25, [25, 50]),
        ];
    }
}

it('drives a Livewire grid from a shared GridDefinition', function () {
    $component = new class() extends TurbineTable
    {
        public string $tableName = 'shared-dishes';

        protected function definition(): GridSchema
        {
            return new SharedDishesGrid();
        }
    };

    Livewire::test($component::class)
        ->assertSee('Pastel')
        ->assertSee('Francesinha')
        ->set('search', 'Peixada')
        ->assertSee('Peixada')
        ->assertDontSee('Francesinha');
});

it('resolves columns, fields and setUp through the definition', function () {
    $component = new class() extends PowerGridComponent
    {
        public string $tableName = 'shared-dishes-columns';

        protected function definition(): GridSchema
        {
            return new SharedDishesGrid();
        }
    };

    expect($component->columns())->toHaveCount(2)
        ->and($component->fields())->toBeInstanceOf(PowerGridFields::class)
        ->and($component->fields()->fields)->toHaveKeys(['id', 'name'])
        ->and($component->setUp())->toHaveKey('footer');
});

it('keeps the native behaviour when no definition is set', function () {
    $component = new class() extends PowerGridComponent
    {
        public string $tableName = 'native-dishes';

        public function datasource(): mixed
        {
            return collect([['id' => 1, 'name' => 'Coxinha']]);
        }

        public function fields(): PowerGridFields
        {
            return PowerGrid::fields()->add('id')->add('name');
        }

        public function columns(): array
        {
            return [
                Column::make('Id', 'id'),
                Column::make('Name', 'name')->searchable(),
            ];
        }
    };

    Livewire::test($component::class)->assertSee('Coxinha');

    expect($component->setUp())->toBe([]);
});

class OrderedDishesGrid extends SharedDishesGrid
{
    public string $sortField = 'name';

    public string $sortDirection = 'desc';

    public function columns(): array
    {
        return [
            Column::make('Id', 'id')->sortable(),
            Column::make('Name', 'name')->sortable(),
        ];
    }

    public function rowUrl(object $row): ?string
    {
        return $row->id === 2 ? null : '/dishes/'.$row->id;
    }
}

class OrderedDishesTable extends TurbineTable
{
    public string $tableName = 'ordered-dishes';

    protected function definition(): GridSchema
    {
        return new OrderedDishesGrid();
    }
}

class OrderedDishesTableWithOwnMembers extends OrderedDishesTable
{
    // The same value PowerGrid has by default, but written by the app.
    public string $sortField = 'id';

    public function rowUrl(object $row): ?string
    {
        return '/own/'.$row->id;
    }
}

it('starts with the order of the definition, until the user picks a column', function () {
    Livewire::test(OrderedDishesTable::class)
        ->assertSet('sortField', 'name')
        ->assertSet('sortDirection', 'desc')
        ->assertSeeInOrder(['Peixada', 'Pastel', 'Francesinha'])
        ->call('sortBy', 'id')
        ->assertSet('sortField', 'id')
        ->assertSet('sortDirection', 'asc')
        ->assertSeeInOrder(['Pastel', 'Francesinha', 'Peixada'])
        ->call('$refresh')
        ->assertSet('sortField', 'id');
});

it('keeps an order set in the component over the one of the definition', function () {
    Livewire::test(OrderedDishesTableWithOwnMembers::class)
        ->assertSet('sortField', 'id')
        ->assertSet('sortDirection', 'asc');

    Livewire::test(OrderedDishesTable::class, ['sortDirection' => 'desc'])
        ->assertSet('sortField', 'id')
        ->assertSet('sortDirection', 'desc');
});

it('restores the persisted order over the one of the definition', function () {
    config()->set('livewire-powergrid.persist_driver', 'session');

    $component = new class() extends OrderedDishesTable
    {
        public string $tableName = 'ordered-dishes-persisted';

        public function setUp(): array
        {
            $this->persist(['sorting']);

            return parent::setUp();
        }
    };

    Livewire::test($component::class)->assertSet('sortField', 'name')->call('sortBy', 'id');

    Livewire::test($component::class)->assertSet('sortField', 'id')->assertSet('sortDirection', 'asc');
});

it('sends the order of the definition as data, but never over the one of the user', function () {
    $names = fn (PowerGridComponent $table, array $query = []) => array_column(
        $table->toDataArray(Request::create('/', 'GET', ['powergrid' => $query]))->data,
        'name',
    );

    expect($names(new OrderedDishesTable()))->toBe(['Peixada', 'Pastel', 'Francesinha'])
        ->and($names(new OrderedDishesTable(), ['sortField' => 'id', 'sortDirection' => 'asc']))->toBe(['Pastel', 'Francesinha', 'Peixada'])
        ->and($names(Livewire::test(OrderedDishesTable::class)->call('sortBy', 'id')->instance()))->toBe(['Pastel', 'Francesinha', 'Peixada']);
});

it('opens the address the definition gives to a row', function () {
    expect((new OrderedDishesTable())->toDataArray(Request::create('/'))->rowUrls)->toBe(['3' => '/dishes/3', '1' => '/dishes/1']);

    Livewire::test(OrderedDishesTable::class)
        ->assertSeeHtml('data-pg-row-url="/dishes/1"')
        ->assertSeeHtml('data-pg-row-url="/dishes/3"')
        ->assertDontSeeHtml('/dishes/2');

    Livewire::test(OrderedDishesTableWithOwnMembers::class)
        ->assertSeeHtml('data-pg-row-url="/own/2"')
        ->assertDontSeeHtml('/dishes/');
});
