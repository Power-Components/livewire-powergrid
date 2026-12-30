<?php

// Client input hardening: the browser may only change grid state the server exposes to it.

use Livewire\Exceptions\MethodNotFoundException;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;
use PowerComponents\LivewirePowerGrid\{Column, PowerGridComponent, PowerGridFields};
use PowerComponents\LivewirePowerGrid\Components\Exports\OpenSpout\v5\ExportToCsv;
use PowerComponents\LivewirePowerGrid\Components\SetUp\Exportable;
use PowerComponents\LivewirePowerGrid\Facades\{Filter, PowerGrid};
use PowerComponents\LivewirePowerGrid\Tests\Concerns\Models\Dish;
use PowerComponents\LivewirePowerGrid\Traits\WithExport;

uses()->group('security');

class ClientInputHardeningTable extends PowerGridComponent
{
    use WithExport;

    public string $tableName = 'client-input-hardening';

    public function datasource(): mixed
    {
        return Dish::query();
    }

    public function setUp(): array
    {
        return [
            PowerGrid::exportable('hardening')->type('csv'),
            PowerGrid::header()->showSoftDeletes(),
            PowerGrid::footer()->showPerPage(10),
        ];
    }

    public function fields(): PowerGridFields
    {
        return PowerGrid::fields()->add('id')->add('name');
    }

    public function columns(): array
    {
        return [
            Column::make('Id', 'id'),
            Column::make('Name', 'name'),
            Column::make('Stored at', 'stored_at')->hidden(),
        ];
    }

    public function filters(): array
    {
        return [Filter::inputText('name')];
    }
}

class ClientInputPlainTable extends PowerGridComponent
{
    public string $tableName = 'client-input-plain';

    public function datasource(): mixed
    {
        return Dish::query();
    }

    public function setUp(): array
    {
        return [PowerGrid::footer()->showPerPage(10)];
    }

    public function fields(): PowerGridFields
    {
        return PowerGrid::fields()->add('id')->add('name');
    }

    public function columns(): array
    {
        return [Column::make('Id', 'id'), Column::make('Name', 'name')];
    }
}

it('rejects a browser change to a column field', function () {
    Livewire::test(ClientInputHardeningTable::class)->set('columns.1.field', 'stored_at');
})->throws(CannotUpdateLockedPropertyException::class);

it('rejects a browser change to a column custom view', function () {
    Livewire::test(ClientInputHardeningTable::class)->set('columns.0.customContent', ['view' => 'x', 'params' => []]);
})->throws(CannotUpdateLockedPropertyException::class);

it('rejects a browser change to the checkbox attribute', function () {
    Livewire::test(ClientInputHardeningTable::class)->set('checkboxAttribute', 'stored_at');
})->throws(CannotUpdateLockedPropertyException::class);

it('rejects a browser change to the theme', function () {
    Livewire::test(ClientInputHardeningTable::class)->set('theme.root', 'x');
})->throws(CannotUpdateLockedPropertyException::class);

it('does not expose the checkbox setter as a browser action', function () {
    Livewire::test(ClientInputHardeningTable::class)->call('showCheckBox', 'stored_at');
})->throws(MethodNotFoundException::class);

it('does not expose the radio setter as a browser action', function () {
    Livewire::test(ClientInputHardeningTable::class)->call('showRadioButton', 'stored_at');
})->throws(MethodNotFoundException::class);

it('does not expose the datasource method as a browser action', function () {
    Livewire::test(ClientInputHardeningTable::class)->call('datasource');
})->throws(MethodNotFoundException::class);

it('does not expose the queued-export method as a browser action', function () {
    Livewire::test(ClientInputHardeningTable::class)->call('runOnQueue', 'App\\Jobs\\Example', 'csv');
})->throws(MethodNotFoundException::class);

it('rejects a browser change to the soft-delete gate', function () {
    Livewire::test(ClientInputHardeningTable::class)->set('setUp.header.softDeletes', true);
})->throws(CannotUpdateLockedPropertyException::class);

it('rejects a browser change to an included view name', function () {
    Livewire::test(ClientInputHardeningTable::class)->set('setUp.header.includeViewOnTop', 'welcome');
})->throws(CannotUpdateLockedPropertyException::class);

it('rejects a browser change to a whole setUp section', function (string $path, array $value) {
    Livewire::test(ClientInputPlainTable::class)->set($path, $value);
})->with([
    'root' => ['setUp', []],
    'header' => ['setUp.header', ['searchInput' => true]],
    'footer' => ['setUp.footer', ['perPage' => 25]],
])->throws(CannotUpdateLockedPropertyException::class);

it('keeps the rows-per-page selector writable', function () {
    $test = Livewire::test(ClientInputHardeningTable::class)->set('setUp.footer.perPage', 25)->call('$refresh');
    expect(data_get($test->get('setUp'), 'footer.perPage'))->toBe(25);
});

it('ignores a filter for a column that was not declared filterable', function () {
    $name = Dish::query()->orderBy('id')->value('name');
    $test = Livewire::test(ClientInputHardeningTable::class)
        ->set('filters', ['input_text' => ['stored_at' => 'no-such-value'], 'input_text_options' => ['stored_at' => 'is']])
        ->call('$refresh');
    expect($test->html())->toContain($name);
});

it('still applies a filter for a declared column', function () {
    $name = Dish::query()->orderBy('id')->value('name');
    $test = Livewire::test(ClientInputHardeningTable::class)
        ->set('filters', ['input_text' => ['name' => 'no-such-value'], 'input_text_options' => ['name' => 'is']])
        ->call('$refresh');
    expect($test->html())->not->toContain($name);
});

it('applies the trashed option only when the grid enabled soft deletes', function (string $table, bool $applied) {
    $dish = Dish::query()->orderBy('id')->first();
    $dish->delete();

    $test = Livewire::test($table)->set('softDeletes', 'withTrashed');

    expect(str_contains($test->html(), $dish->name))->toBe($applied);
})->with([
    'enabled' => [ClientInputHardeningTable::class, true],
    'not enabled' => [ClientInputPlainTable::class, false],
]);

it('writes only a field declared editable through inputTextChanged', function () {
    $test = Livewire::test(ClientInputHardeningTable::class)
        ->call('inputTextChanged', '0', 'tableName', 'changed');

    expect($test->get('tableName'))->toBe('client-input-hardening');
});

it('neutralises a value that a spreadsheet would read as a formula on export', function () {
    $file = 'hardening-'.uniqid();

    $export = (new ExportToCsv())->fileName($file);
    $column = Column::make('Name', 'name');
    $column->visibleInExport = true;
    $column->hidden = false;
    $export->setData([$column], collect([(object) ['name' => '=1+1']]));

    $build = (new ReflectionClass($export))->getMethod('build');
    $build->setAccessible(true);
    $build->invoke($export, new Exportable($file));

    $lines = explode("\n", trim(file_get_contents(storage_path($file.'.csv'))));
    @unlink(storage_path($file.'.csv'));

    expect($lines[1])->toContain("'=1+1");
})->requiresOpenSpout();
