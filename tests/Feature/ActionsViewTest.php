<?php

use Livewire\Livewire;
use PowerComponents\LivewirePowerGrid\{Column, PowerGridComponent, PowerGridFields};
use PowerComponents\LivewirePowerGrid\Facades\PowerGrid;

it('can render actionsFromView property', function () {
    $component = new class() extends PowerGridComponent
    {
        public string $tableName = 'test-actions-view';

        public function datasource()
        {
            return collect([
                ['id' => 1, 'name' => 'Dish 1'],
                ['id' => 2, 'name' => 'Dish 2'],
            ]);
        }

        public function fields(): PowerGridFields
        {
            return PowerGrid::fields()
                ->add('id')
                ->add('name');
        }

        public function columns(): array
        {
            return [
                Column::make('Id', 'id'),
                Column::make('Name', 'name'),
                Column::action('Action'),
            ];
        }

        public function actionsFromView($row)
        {
            return view('livewire-powergrid::tests.actions-view', compact('row'));
        }
    };

    Livewire::test($component::class)
        ->assertSeeInOrder([
            'Dish From Actions View: 1',
            'Dish From Actions View: 2',
        ]);
});

it('renders the themed actions wrapper and actionsFromView in every row', function () {
    config(['livewire-powergrid.theme_overrides' => [
        'table' => ['body' => ['td' => ['actions_wrapper' => 'sentinel-actions-wrapper']]],
    ]]);

    $component = new class() extends PowerGridComponent
    {
        public string $tableName = 'test-actions-wrapper';

        public function datasource()
        {
            return collect([
                ['id' => 1, 'name' => 'Dish 1'],
                ['id' => 2, 'name' => 'Dish 2'],
                ['id' => 3, 'name' => 'Dish 3'],
            ]);
        }

        public function fields(): PowerGridFields
        {
            return PowerGrid::fields()
                ->add('id')
                ->add('name');
        }

        public function columns(): array
        {
            return [
                Column::make('Id', 'id'),
                Column::make('Name', 'name'),
                Column::action('Action'),
            ];
        }

        public function actionsFromView($row)
        {
            return view('livewire-powergrid::tests.actions-view', compact('row'));
        }
    };

    $html = Livewire::test($component::class)->html();

    expect(substr_count($html, 'class="sentinel-actions-wrapper'))->toBe(3)
        ->and(substr_count($html, 'Dish From Actions View:'))->toBe(3);
});
