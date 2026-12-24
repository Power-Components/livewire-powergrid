<?php

use Livewire\Livewire;
use PowerComponents\LivewirePowerGrid\{Column, PowerGridComponent, PowerGridFields};
use PowerComponents\LivewirePowerGrid\Facades\PowerGrid;

function largePageTable(): string
{
    $component = new class() extends PowerGridComponent
    {
        public string $tableName = 'large-page';

        public int $rows = 2;

        public string $feature = '';

        public function setUp(): array
        {
            return array_filter([
                PowerGrid::footer()->showPerPage(50),
                $this->feature === 'responsive' ? PowerGrid::responsive() : null,
                $this->feature === 'detail' ? PowerGrid::detail()->view('livewire-powergrid::tests.detail') : null,
            ]);
        }

        public function datasource()
        {
            return collect(range(1, $this->rows))->map(fn (int $id) => ['id' => $id, 'name' => "Dish {$id}", 'kind' => 'Fruit']);
        }

        public function fields(): PowerGridFields
        {
            return PowerGrid::fields()->add('id')->add('name')->add('kind');
        }

        public function columns(): array
        {
            return [Column::make('Name', 'name')->searchable()->sortable(), Column::make('Kind', 'kind')];
        }
    };

    return $component::class;
}

// Livewire walks every previous sibling of each wire:* element, so markers between rows make big pages quadratic.
it('does not add Livewire markers per row', function (array $params) {
    $markers = fn (int $rows) => substr_count(Livewire::test(largePageTable(), [...$params, 'rows' => $rows])->html(), '<!--[if BLOCK]>');

    expect($markers(20))->toBe($markers(2));
})->with([
    'plain' => [[]],
    'grouping' => [['groupBy' => 'kind']],
    'responsive' => [['feature' => 'responsive']],
    'detail' => [['feature' => 'detail']],
]);

it('keeps the ids of a Collection datasource out of the snapshot', function () {
    $filtered = fn ($test) => data_get($test->snapshot, 'data.filtered.0');

    $test = Livewire::test(largePageTable(), ['rows' => 200]);
    expect($filtered($test))->toBe([]);

    $test->call('sortBy', 'name');
    expect($filtered($test))->toBe([]);

    $test->set('search', 'Dish 20')->assertSee('Dish 200')->assertDontSee('Dish 19');
    expect($filtered($test))->toBe([]);
});
