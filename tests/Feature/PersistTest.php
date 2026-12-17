<?php

use Illuminate\Auth\GenericUser;
use Illuminate\Support\Facades\{Cache, Cookie};
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use PowerComponents\LivewirePowerGrid\Facades\{Filter, PowerGrid};
use PowerComponents\LivewirePowerGrid\PowerGridComponent;
use PowerComponents\LivewirePowerGrid\Tests\Concerns\Components\DishTableBase;
use PowerComponents\LivewirePowerGrid\Themes\Tailwind;

use function PowerComponents\LivewirePowerGrid\Tests\Plugins\livewire;

$component = new class() extends DishTableBase
{
    public function setUp(): array
    {
        $this->persist(['filters', 'enabledFilters']);

        return parent::setUp();
    }

    public function filters(): array
    {
        return array_merge(parent::filters(), [
            Filter::inputText('name'),
        ]);
    }
};

$params = [
    'tailwind -> id' => [$component::class, Tailwind::class, 'name'],
];

$multiSortComponent = new class() extends DishTableBase
{
    public bool $multiSort = true;

    public function setUp(): array
    {
        $this->persist(['sorting']);

        return parent::setUp();
    }
};

it('should be able to set persist_driver for session', function (string $componentString, string $theme, string $field) {
    config()->set('livewire-powergrid.persist_driver', 'session');

    $component = livewire($componentString)
        ->call('setTestThemeClass', $theme);

    /** @var PowerGridComponent $component */
    expect($component->filters)
        ->toMatchArray([]);

    /** @var Testable $component */
    $component->call('putFilterRecord', $field, 'input_text', 'ba', null, 'test')
        ->call('commitFilters');

    expect(session('pg7:testing-dish-table'))->toBe('{"filters":{"'.$field.'":{"type":"input_text","value":"ba","label":"test"}}}');
})->group('filters')
    ->with($params);

it('should be able to set persist_driver for cookies', function (string $componentString, string $theme, string $field) {
    config()->set('livewire-powergrid.persist_driver', 'cookies');

    $component = livewire($componentString)
        ->call('setTestThemeClass', $theme);

    /** @var PowerGridComponent $component */
    expect($component->filters)
        ->toMatchArray([]);

    /** @var Testable $component */
    $component->call('putFilterRecord', $field, 'input_text', 'ba', null, 'test')
        ->call('commitFilters');

    expect(Cookie::queued('pg7:testing-dish-table')->getValue())->toBe('{"filters":{"'.$field.'":{"type":"input_text","value":"ba","label":"test"}}}');
})
    ->with($params);

it('should persist sorting state when multiSort is enabled', function () use ($multiSortComponent) {
    config()->set('livewire-powergrid.persist_driver', 'session');

    livewire($multiSortComponent::class)
        ->call('sortBy', 'name')
        ->call('sortBy', 'id');

    expect(session('pg7:testing-dish-table'))
        ->toBe('{"sortField":"id","sortDirection":"asc","sortArray":{"name":"asc","id":"asc"},"multiSort":true}');
})->group('sorting');

it('should restore the persisted sortArray when multiSort is enabled', function () use ($multiSortComponent) {
    config()->set('livewire-powergrid.persist_driver', 'session');

    livewire($multiSortComponent::class)
        ->call('sortBy', 'name');

    // A fresh mount must read the sortArray back from the persist storage.
    $component = livewire($multiSortComponent::class);

    /** @var PowerGridComponent $component */
    expect($component->sortArray)
        ->toMatchArray(['name' => 'asc'])
        ->and($component->multiSort)
        ->toBeTrue();
})->group('sorting');

it('ignores state stored under the 6.x persist key', function () use ($multiSortComponent) {
    config()->set('livewire-powergrid.persist_driver', 'session');

    session()->put('pg:testing-dish-table', '{"filters":{"select":{"name":"x"}},"enabledFilters":[],"sortField":"name","sortDirection":"desc","sortArray":{"name":"desc"},"multiSort":true}');

    $component = livewire($multiSortComponent::class);

    /** @var PowerGridComponent $component */
    expect($component->sortArray)->toBe([])
        ->and(session('pg:testing-dish-table'))->not->toBeNull();
})->group('sorting');

it('should not be able to set invalid persist driver', function (string $componentString, string $theme) {
    // change config
    config()->set('livewire-powergrid.persist_driver', 'invalid');

    expect(static function () use ($componentString, $theme) {
        livewire($componentString)
            ->call('setTestThemeClass', $theme);
    })->toThrow(Exception::class);
})
    ->with($params);

it('scopes the cache persist key per user', function (string $componentString, string $theme, string $field) {
    config()->set('livewire-powergrid.persist_driver', 'cache');

    $this->actingAs(new GenericUser(['id' => 1]));

    livewire($componentString)
        ->call('setTestThemeClass', $theme)
        ->call('putFilterRecord', $field, 'input_text', 'ba', null, 'test')
        ->call('commitFilters');

    expect(Cache::get('pg7:testing-dish-table-u1'))->toContain('"value":"ba"')
        ->and(Cache::get('pg7:testing-dish-table'))->toBeNull();

    $this->actingAs(new GenericUser(['id' => 2]));

    expect(livewire($componentString)->call('setTestThemeClass', $theme)->get('filters'))->toBe([]);
})->with($params);

it('saves and restores columns, column order, and column widths across drivers', function (string $driver) {
    config()->set('livewire-powergrid.persist_driver', $driver);

    if ($driver === 'cache') {
        $this->actingAs(new GenericUser(['id' => 7]));
    }

    $grid = new class() extends DishTableBase
    {
        public string $tableName = 'testing-persist-columns-grid';

        public function setUp(): array
        {
            $this->persist(['columns']);
            $this->resizableColumns();

            return parent::setUp();
        }
    };

    $first = livewire($grid::class)
        ->call('applyColumns', [
            ['field' => 'category_name', 'hidden' => true],
            ['field' => 'name', 'hidden' => false],
            ['field' => 'id', 'hidden' => false],
        ])
        ->call('resizeColumn', 'name', 240);

    $key = $driver === 'cache' ? 'pg7:testing-persist-columns-grid-u7' : 'pg7:testing-persist-columns-grid';

    if ($driver === 'cookies') {
        $cookie = Cookie::queued($key);
        expect($cookie)->not->toBeNull();
        $restored = Livewire::withCookies([$key => $cookie->getValue()])->test($grid::class);
    } else {
        $restored = livewire($grid::class);
    }

    /** @var PowerGridComponent $instance */
    $instance = $restored->instance();

    $fields = array_values(array_map(fn ($col) => data_get($col, 'field'), $instance->columns));
    $categoryCol = collect($instance->columns)->first(fn ($col) => data_get($col, 'field') === 'category_name');

    expect($fields)->toBe(['category_name', 'name', 'id', ''])
        ->and(data_get($categoryCol, 'hidden'))->toBeTrue()
        ->and($instance->columnWidths)->toBe(['name' => 240]);
})->with(['cookies', 'session', 'cache']);

it('saves and restores filters with pills, filter builder, and sorting across drivers', function (string $driver) {
    config()->set('livewire-powergrid.persist_driver', $driver);

    if ($driver === 'cache') {
        $this->actingAs(new GenericUser(['id' => 8]));
    }

    $grid = new class() extends DishTableBase
    {
        public string $tableName = 'testing-persist-all-grid';

        public function setUp(): array
        {
            $this->persist(['columns', 'filters', 'sorting']);

            return array_merge(parent::setUp(), [
                PowerGrid::filterBuilder()->persist(),
            ]);
        }

        public function filters(): array
        {
            return [
                Filter::inputText('name'),
            ];
        }
    };

    livewire($grid::class)
        ->call('putFilterRecord', 'name', 'input_text', 'Pastel', 'contains', 'Dish Name')
        ->call('commitFilters')
        ->call('applyFilterBuilder', [
            'match' => 'and',
            'rows' => [
                ['column' => 'name', 'operator' => 'contains', 'value' => 'Nata', 'boolean' => 'and'],
            ],
        ])
        ->call('sortBy', 'name');

    $key = $driver === 'cache' ? 'pg7:testing-persist-all-grid-u8' : 'pg7:testing-persist-all-grid';

    if ($driver === 'cookies') {
        $cookie = Cookie::queued($key);
        expect($cookie)->not->toBeNull();
        $restored = Livewire::withCookies([$key => $cookie->getValue()])->test($grid::class);
    } else {
        $restored = livewire($grid::class);
    }

    /** @var PowerGridComponent $instance */
    $instance = $restored->instance();

    expect($instance->filters['name'] ?? null)->toMatchArray([
        'type' => 'input_text',
        'value' => 'Pastel',
        'op' => 'contains',
        'label' => 'Dish Name',
    ])
        ->and($instance->enabledFilters)->not->toBeEmpty()
        ->and($instance->enabledFilters[0]['label'] ?? null)->toBe('Dish Name')
        ->and($instance->filterBuilder['rows'][0]['value'] ?? null)->toBe('Nata')
        ->and($instance->sortField)->toBe('name')
        ->and($instance->sortDirection)->toBe('asc');
})->with(['cookies', 'session', 'cache']);
