<?php

use Laravel\Scout\{Builder as ScoutBuilder, ScoutServiceProvider, Searchable};
use Livewire\Livewire;
use PowerComponents\LivewirePowerGrid\{Column, PowerGridComponent, PowerGridFields};
use PowerComponents\LivewirePowerGrid\Facades\PowerGrid;
use PowerComponents\LivewirePowerGrid\Tests\Concerns\Models\Category;

class ScoutCategory extends Category
{
    use Searchable;

    public function toSearchableArray(): array
    {
        return ['id' => $this->id, 'name' => $this->name];
    }
}

class ScoutCategoriesTable extends PowerGridComponent
{
    public string $tableName = 'scout-categories';

    public function datasource(): ScoutBuilder
    {
        return ScoutCategory::search();
    }

    public function setUp(): array
    {
        return [
            PowerGrid::footer()->showPerPage(5)->pageName('categories'),
        ];
    }

    public function fields(): PowerGridFields
    {
        return PowerGrid::fields()->add('id')->add('name');
    }

    public function columns(): array
    {
        return [
            Column::make('Id', 'id')->sortable(),
            Column::make('Name', 'name'),
        ];
    }
}

it('paginates a Scout datasource', function (string $engine) {
    $this->app->register(ScoutServiceProvider::class);
    config()->set('scout.driver', $engine);

    Livewire::test(ScoutCategoriesTable::class)
        ->assertSee('Carnes')
        ->assertDontSee('Sopas')
        ->call('gotoPage', 2, 'categories')
        ->assertSee('Sopas')
        ->assertDontSee('Carnes');
})->with(['collection', 'database']);

it('shows every row of a Scout datasource with "all" rows per page', function (string $engine) {
    $this->app->register(ScoutServiceProvider::class);
    config()->set('scout.driver', $engine);

    Livewire::test(ScoutCategoriesTable::class)
        ->assertDontSee('Sopas')
        ->set('setUp.footer.perPage', 0)
        ->assertSee('Carnes')
        ->assertSee('Sopas');
})->with(['collection', 'database']);
