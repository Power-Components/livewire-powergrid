<?php

use Illuminate\Database\Eloquent\Builder;
use PowerComponents\LivewirePowerGrid\DataSource\Processors\Database\Handlers\SearchHandlerContract;
use PowerComponents\LivewirePowerGrid\Facades\Filter;
use PowerComponents\LivewirePowerGrid\Tests\Concerns\Components\RelationSearchTable;
use PowerComponents\LivewirePowerGrid\Tests\Concerns\Models\Dish;
use PowerComponents\LivewirePowerGrid\Themes\{Bootstrap5, DaisyUI, Tailwind};

use function PowerComponents\LivewirePowerGrid\Tests\Plugins\livewire;

it('searches data using relation search', function (string $component, object $params) {
    livewire($component)
        ->call('setTestThemeClass', $params->theme)
        ->set('search', 'Sobremesas')
        ->assertSee('Pastel de Nata')
        ->assertDontSee('борщ')
        ->set('search', 'Pastel de Nata')
        ->assertSee('Pastel de Nata')
        ->set('search', 'Sopas')
        ->assertSee('борщ')
        ->set('search', 'борщ')
        ->assertSee('борщ')
        ->assertDontSee('Pastel de Nata');
})->with([
    'tailwind' => [RelationSearchTable::class, (object) ['theme' => Tailwind::class]],
    'bootstrap' => [RelationSearchTable::class, (object) ['theme' => Bootstrap5::class]],
    'daisyui' => [RelationSearchTable::class, (object) ['theme' => DaisyUI::class]],
]);

it('keeps the datasource() constraints and the filters in a relation search', function () {
    $component = new class() extends RelationSearchTable
    {
        public function query(): Builder
        {
            return parent::query()->where('in_stock', true);
        }

        public function filters(): array
        {
            return [Filter::inputText('name')];
        }
    };

    // "Carnes" is the category of all these dishes; "Francesinha" is out of stock.
    livewire($component::class)
        ->set('search', 'Carnes')
        ->assertSee('Peixada da chef Nábia')
        ->assertSee('Carne Louca')
        ->assertDontSee('Francesinha')
        ->set('filters', filterInputText('Louca', 'contains', 'name'))
        ->assertSee('Carne Louca')
        ->assertDontSee('Peixada da chef Nábia');
});

it('joins a nested table of the relation search on the root query', function () {
    $component = new class() extends RelationSearchTable
    {
        public string $search = 'McDonalds';

        public function relationSearch(): array
        {
            return ['chefs' => ['restaurants' => ['name']]];
        }
    };

    $query = Dish::query()->join('chefs', 'dishes.chef_id', '=', 'chefs.id');

    app()->makeWith(SearchHandlerContract::class, ['component' => $component])->apply($query);

    expect(collect($query->getQuery()->joins)->pluck('table')->all())->toBe(['chefs', 'restaurants']);
});
