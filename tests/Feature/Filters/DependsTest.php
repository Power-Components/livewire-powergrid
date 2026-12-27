<?php

use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Livewire\Mechanisms\HandleComponents\ComponentContext;
use PowerComponents\LivewirePowerGrid\{Column, PowerGridComponent, PowerGridFields};
use PowerComponents\LivewirePowerGrid\Facades\{Filter, PowerGrid};
use PowerComponents\Partials\PartialsHook;

function dependsComponent(bool $multiple = false, bool $depends = true): PowerGridComponent
{
    $component = new class() extends PowerGridComponent
    {
        public static bool $multiple = false;

        public static bool $depends = true;

        public string $tableName = 'test-depends';

        public function datasource()
        {
            return collect([
                ['id' => 1, 'name' => 'Dish 1', 'category_id' => 1, 'chef_id' => 1],
                ['id' => 2, 'name' => 'Dish 2', 'category_id' => 2, 'chef_id' => 2],
            ]);
        }

        public function setUp(): array
        {
            return [
                PowerGrid::header()->showSearchInput(),
            ];
        }

        public function filters(): array
        {
            return [
                Filter::select('category_id')
                    ->dataSource(collect([['id' => 1, 'name' => 'Cat 1'], ['id' => 2, 'name' => 'Cat 2']]))
                    ->optionValue('id')
                    ->optionLabel('name'),

                (self::$multiple ? Filter::multiSelect('chef_id') : Filter::select('chef_id'))
                    ->depends(self::$depends ? ['category_id'] : [])
                    ->dataSource(function ($depends) {
                        if ($depends === []) {
                            return collect([['id' => 1, 'name' => 'Any chef']]);
                        }

                        $catId = data_get($depends, 'category_id');
                        if ($catId == 1) {
                            return collect([['id' => 1, 'name' => 'Chef for Cat 1']]);
                        }
                        if ($catId == 2) {
                            return collect([['id' => 2, 'name' => 'Chef for Cat 2']]);
                        }

                        return collect([]);
                    })
                    ->optionValue('id')
                    ->optionLabel('name'),
            ];
        }

        public function fields(): PowerGridFields
        {
            return PowerGrid::fields()->add('id')->add('name');
        }

        public function columns(): array
        {
            return [
                Column::make('Name', 'name'),
                Column::make('Category', 'category_id'),
                Column::make('Chef', 'chef_id'),
            ];
        }
    };

    $component::$multiple = $multiple;
    $component::$depends = $depends;

    return $component;
}

/** HTML the partials hook ships to the browser: wire:partial.ignore blocks are emptied there. */
function dependsClientHtml(Testable $test): string
{
    $hook = new PartialsHook();
    $hook->setComponent($test->instance());
    $hook->dehydrate($context = new ComponentContext($test->instance()));

    return implode('', $context->effects['partialFragments'] ?? []);
}

it('"depends" works properly in select', function () {
    $component = dependsComponent();

    Livewire::test($component::class)
        ->set('filters.category_id.value', 1)
        ->assertSeeHtml('Chef for Cat 1')
        ->assertDontSeeHtml('Chef for Cat 2')
        ->set('filters.category_id.value', 2)
        ->assertDontSeeHtml('Chef for Cat 1')
        ->assertSeeHtml('Chef for Cat 2');
});

it('sends the refreshed dependent select options to the client', function () {
    $test = Livewire::test(dependsComponent()::class);

    $test->set('filters.category_id.value', 1);

    expect(dependsClientHtml($test))->toContain('Chef for Cat 1')
        ->not->toContain('Chef for Cat 2');

    $test->set('filters.category_id.value', 2);

    expect(dependsClientHtml($test))->toContain('Chef for Cat 2')
        ->not->toContain('Chef for Cat 1');

    $test->call('clearFilter', 'category_id');

    expect(dependsClientHtml($test))->toContain('wire:partial="pg-inline-filter-chef_id-test-depends"')
        ->not->toContain('Chef for Cat');
});

it('starts a dependent filter over when its options change', function (bool $multiple) {
    $test = Livewire::test(dependsComponent(multiple: $multiple)::class);

    $key = function () use ($test): string {
        preg_match('/wire:key="(filter-chef_id-[^"]+)"/', dependsClientHtml($test), $match);

        return $match[1] ?? '';
    };

    $first = $test->set('filters.category_id.value', 1) ? $key() : '';
    expect($first)->not->toBe('')
        ->and(dependsClientHtml($test))->toContain('Chef for Cat 1');

    // Same options: the filter keeps its state.
    $test->set('filters.chef_id.value', $multiple ? ['1'] : '1');
    expect($key())->toBe($first);

    $test->set('filters.category_id.value', 2);
    expect($key())->not->toBe('')->not->toBe($first)
        ->and(dependsClientHtml($test))->toContain('Chef for Cat 2')
        ->not->toContain('Chef for Cat 1');
})->with(['select' => false, 'multi select' => true]);

it('leaves filters without depends alone, so typed values are kept', function () {
    $test = Livewire::test(dependsComponent()::class)->set('filters.category_id.value', 1);

    expect(dependsClientHtml($test))->not->toContain('pg-inline-filter-category_id-');
});

it('keeps a multi select without depends running on later renders', function () {
    $test = Livewire::test(dependsComponent(multiple: true, depends: false)::class)->assertSeeHtml('Any chef');

    $key = function () use ($test): string {
        preg_match('/wire:key="(filter-chef_id[^"]*)"/', $test->html(), $match);

        return $match[1] ?? '';
    };

    $first = $key();

    // Partial updates leave the options blank, as the filter row is not sent again.
    $test->set('search', 'Dish')->assertDontSeeHtml('Any chef');
    expect($first)->not->toBe('')->and($key())->toBe($first);

    // A full render draws the row again, options included.
    $test->call('$refresh')->assertSeeHtml('Any chef');
    expect($key())->toBe($first);
});
