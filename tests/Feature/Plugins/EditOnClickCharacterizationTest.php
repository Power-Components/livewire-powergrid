<?php

use Illuminate\Support\Collection;
use Livewire\Livewire;
use PowerComponents\LivewirePowerGrid\{Column, PowerGridComponent, PowerGridFields};
use PowerComponents\LivewirePowerGrid\Facades\{PowerGrid, Rule};
use PowerComponents\LivewirePowerGrid\Tests\Concerns\Models\Dish;

it('renders editOnClick HTML with fallback, saveOnMouseOut, and permission rules', function () {
    $component = new class() extends PowerGridComponent
    {
        public string $tableName = 'edit-on-click-html';

        /** @var array<string, mixed> */
        public array $name = [];

        /** @var array<string, mixed> */
        public array $notes = [];

        public function datasource(): Collection
        {
            return collect([
                ['id' => 1, 'name' => 'Pizza', 'notes' => null, 'locked' => false],
                ['id' => 2, 'name' => 'Pasta', 'notes' => 'Hot', 'locked' => true],
            ]);
        }

        public function fields(): PowerGridFields
        {
            return PowerGrid::fields()
                ->add('id')
                ->add('name')
                ->add('notes');
        }

        public function actionRules(mixed $row): array
        {
            return [
                Rule::editOnClick('name')->when(fn ($row) => (bool) data_get($row, 'locked'))->disable(),
            ];
        }

        public function columns(): array
        {
            return [
                Column::make('ID', 'id'),
                Column::make('Name', 'name')->editOnClick(hasPermission: true, saveOnMouseOut: true),
                Column::make('Notes', 'notes')->editOnClick(hasPermission: false, fallback: 'No notes'),
            ];
        }
    };

    $html = Livewire::test($component::class)->html();

    expect($html)
        ->toContain('x-data="pgEditable"')
        ->toContain('&quot;saveOnMouseOut&quot;:true')
        ->toContain('x-on:mousedown.outside="save()"')
        ->toContain('&quot;id&quot;:1')
        ->not->toContain('&quot;id&quot;:2')
        ->not->toContain('No notes');
});

it('renders fallback text when editOnClick has permission and value is null', function () {
    $component = new class() extends PowerGridComponent
    {
        public string $tableName = 'edit-on-click-fallback';

        /** @var array<string, mixed> */
        public array $notes = [];

        public function datasource(): Collection
        {
            return collect([
                ['id' => 1, 'notes' => null],
            ]);
        }

        public function fields(): PowerGridFields
        {
            return PowerGrid::fields()->add('id')->add('notes');
        }

        public function columns(): array
        {
            return [
                Column::make('ID', 'id'),
                Column::make('Notes', 'notes')->editOnClick(hasPermission: true, fallback: 'Empty note'),
            ];
        }
    };

    $html = Livewire::test($component::class)->html();

    expect($html)
        ->toContain('x-data="pgEditable"')
        ->toContain('Empty note')
        ->toContain('&quot;saveOnMouseOut&quot;:false')
        ->not->toContain('x-on:mousedown.outside="save()"');
});

it('saves editOnClick via component property and onPluginUpdated without auto-saving Eloquent model, and dispatches close event', function () {
    $dish = Dish::query()->firstOrFail();
    $originalName = $dish->name;

    $component = new class() extends PowerGridComponent
    {
        public string $tableName = 'edit-on-click-save';

        /** @var array<string, mixed> */
        public array $name = [];

        /** @var list<array{plugin: string, event: string, params: array<string, mixed>}> */
        public array $updatedCalls = [];

        public function datasource()
        {
            return Dish::query();
        }

        public function fields(): PowerGridFields
        {
            return PowerGrid::fields()->add('id')->add('name');
        }

        public function columns(): array
        {
            return [
                Column::make('ID', 'id'),
                Column::make('Name', 'name')->editOnClick(hasPermission: true),
            ];
        }

        public function onPluginUpdated(string $plugin, string $event, array $params): void
        {
            $this->updatedCalls[] = compact('plugin', 'event', 'params');
        }
    };

    Livewire::test($component::class)
        ->dispatch('pg:editable-edit-on-click-save', 'name', $dish->id, 'Updated via editOnClick')
        ->assertSet("name.{$dish->id}", 'Updated via editOnClick')
        ->assertSet('updatedCalls', [[
            'plugin' => 'editable',
            'event' => 'updated',
            'params' => ['id' => (string) $dish->id, 'field' => 'name', 'value' => 'Updated via editOnClick'],
        ]])
        ->assertDispatched('pg:editable-close-'.$dish->id);

    // editOnClick delegates persistence to onPluginUpdated() rather than auto-saving the Eloquent model.
    expect($dish->fresh()->name)->toBe($originalName);
});
