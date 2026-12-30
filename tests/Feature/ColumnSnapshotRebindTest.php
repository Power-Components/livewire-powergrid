<?php

use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;
use PowerComponents\LivewirePowerGrid\{Column, PowerGridComponent, PowerGridFields};
use PowerComponents\LivewirePowerGrid\Facades\PowerGrid;

uses()->group('snapshot');

class SnapshotHarness extends PowerGridComponent
{
    public string $tableName = 'snapshot-rebind';

    public function setUp(): array
    {
        return [
            PowerGrid::exportable('dishes-export')
                ->type('csv'),
            PowerGrid::footer()->showPerPage(10),
        ];
    }

    public function datasource()
    {
        return collect([
            ['id' => 1, 'name' => 'Pastel', 'secret' => 'hidden-value'],
        ]);
    }

    public function fields(): PowerGridFields
    {
        return PowerGrid::fields()->add('id')->add('name')->add('secret');
    }

    public function columns(): array
    {
        return [
            Column::make('Name', 'name'),
            Column::make('Secret', 'secret')->hidden(),
        ];
    }
}

function columnByField(mixed $columns, string $field): mixed
{
    return collect($columns)->first(fn ($column) => data_get($column, 'field') === $field);
}

it('sets the columns and the setup on the server', function (string $path, mixed $value) {
    Livewire::test(SnapshotHarness::class)->set($path, $value);
})->with([
    'title' => ['columns.0.title', 'Other'],
    'content' => ['columns.0.customContent', ['view' => 'livewire-powergrid::tests.svg', 'params' => []]],
    'visibility' => ['columns.1.forceHidden', false],
    'columns' => ['columns', []],
    'export file' => ['setUp.exportable.fileName', 'other'],
    'export job' => ['setUp.exportable.jobClass', 'App\\Jobs\\Example'],
    'setup' => ['setUp', []],
    'footer' => ['setUp.footer', ['perPage' => 25]],
])->throws(CannotUpdateLockedPropertyException::class);

it('keeps a legitimate hidden flag from toggle columns', function () {
    $test = Livewire::test(SnapshotHarness::class)
        ->call('applyColumns', [['field' => 'name', 'hidden' => true]]);

    expect(data_get(columnByField($test->get('columns'), 'name'), 'hidden'))->toBeTrue();

    $test->call('$refresh');

    expect(data_get(columnByField($test->get('columns'), 'name'), 'hidden'))->toBeTrue();
});

it('rejects a perPage value that is not in the footer allowlist', function () {
    $test = Livewire::test(SnapshotHarness::class)
        ->set('setUp.footer.perPage', 11);

    expect(data_get($test->get('setUp'), 'footer.perPage'))->toBe(10);
});

it('keeps an allowed perPage value across requests', function () {
    $test = Livewire::test(SnapshotHarness::class)
        ->set('setUp.footer.perPage', 25)
        ->call('$refresh');

    expect(data_get($test->get('setUp'), 'footer.perPage'))->toBe(25);
});
