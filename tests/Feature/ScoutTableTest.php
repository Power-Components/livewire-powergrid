<?php

use Laravel\Scout\{Builder as ScoutBuilder, ScoutServiceProvider, Searchable};
use PowerComponents\LivewirePowerGrid\{Button, Column, PowerGridComponent, PowerGridFields};
use PowerComponents\LivewirePowerGrid\Facades\{PowerGrid, Rule};
use PowerComponents\LivewirePowerGrid\Tests\Concerns\Models\Category;

use function PowerComponents\LivewirePowerGrid\Tests\Plugins\livewire;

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
            Column::action('Action'),
        ];
    }

    public function actions($row): array
    {
        return [
            Button::add('edit')->slot("Edit {$row->name}"),
        ];
    }
}

class ScoutEditableCategoryTable extends ScoutCategoriesTable
{
    public array $saved = [];

    public function datasource(): ScoutBuilder
    {
        return ScoutCategory::search()->where('id', 1);
    }

    public function columns(): array
    {
        return [
            Column::make('Id', 'id'),
            Column::make('Name', 'name')->editOnClick(),
            Column::action('Action'),
        ];
    }

    public function actionRules($row): array
    {
        return [Rule::rows()->when(fn ($row) => $row->id === 0)->disableEditOnClick()];
    }

    public function onUpdatedEditable(string|int $id, string $field, string $value): void
    {
        $this->saved[] = [$id, $value];
    }
}

beforeEach(function () {
    $this->app->register(ScoutServiceProvider::class);
});

it('renders the rows and the actions of a Scout datasource', function () {
    config()->set('scout.driver', 'collection');

    // The actions travel in `wire:effects`, which assertSee() strips from the HTML.
    $html = livewire(ScoutCategoriesTable::class)->assertSee('Carnes')->html();

    expect($html)
        ->toContain('Edit Carnes')
        ->not->toContain('Edit Sopas');
});

it('paginates a Scout datasource', function (string $engine) {
    config()->set('scout.driver', $engine);

    livewire(ScoutCategoriesTable::class)
        ->assertSee('Carnes')
        ->assertDontSee('Sopas')
        ->call('gotoPage', 2, 'categories')
        ->assertSee('Sopas')
        ->assertDontSee('Carnes');
})->with(['collection', 'database']);

it('shows every row of a Scout datasource when the rows per page is "all"', function (string $engine) {
    config()->set('scout.driver', $engine);

    livewire(ScoutCategoriesTable::class)
        ->assertDontSee('Sopas')
        ->call('gotoPage', 2, 'categories')
        ->set('setUp.footer.perPage', 0)
        ->assertSee('Carnes')
        ->assertSee('Sopas');
})->with(['collection', 'database']);

// `collection` finds every category and `query()` drops the others afterwards: a page of one would miss "Sopas".
it('shows every row of "all" when query() narrows what the engine found', function (string $engine) {
    config()->set('scout.driver', $engine);

    $table = new class() extends ScoutCategoriesTable
    {
        public function datasource(): ScoutBuilder
        {
            return ScoutCategory::search()->query(fn ($query) => $query->where('name', 'Sopas'));
        }
    };

    livewire($table::class)
        ->set('setUp.footer.perPage', 0)
        ->assertSee('Sopas')
        ->assertDontSee('Carnes');
})->with(['collection', 'database']);

it('searches a Scout datasource', function (string $engine) {
    config()->set('scout.driver', $engine);

    livewire(ScoutCategoriesTable::class)
        ->set('search', 'Sopas')
        ->assertSee('Sopas')
        ->assertDontSee('Carnes');
})->with(['collection', 'database']);

it('saves the cells of the rows of a Scout datasource', function (string $engine, int $id, array $saved) {
    config()->set('scout.driver', $engine);

    livewire(ScoutEditableCategoryTable::class)
        ->dispatch('pg:editable-scout-categories', id: $id, field: 'name', value: 'New')
        ->assertSet('saved', $saved);
})->with(['collection', 'database'])->with([[1, [[1, 'New']]], [2, []]]);
