<?php

use Illuminate\Support\Facades\Config;
use Laravel\Scout\Builder as ScoutBuilder;
use Laravel\Scout\Engines\{Engine, MeilisearchEngine, NullEngine, TypesenseEngine};
use PowerComponents\LivewirePowerGrid\{Column, PowerGridComponent};
use PowerComponents\LivewirePowerGrid\DataSource\Processors\Scout\Pipelines\{Filters, Search, Sorting};
use PowerComponents\LivewirePowerGrid\Facades\Filter;
use PowerComponents\LivewirePowerGrid\Tests\Concerns\Models\Dish;

beforeEach(function () {
    Config::set('livewire-powergrid.filter', 'outside');
});

describe('Scout Search Pipeline', function () {
    it('should add search query to builder when search is provided', function () {
        $component = new class() extends PowerGridComponent
        {
            public string $search = 'test search';
        };

        $builder = new ScoutBuilder(new Dish(), 'initial query');
        $pipeline = new Search($component);

        $result = $pipeline->handle($builder, fn ($builder) => $builder);

        expect($result->query)->toBe('test search,initial query');
    });

    it('should not modify query when search is blank', function () {
        $component = new class() extends PowerGridComponent
        {
            public string $search = '';
        };

        $builder = new ScoutBuilder(new Dish(), 'original query');
        $pipeline = new Search($component);

        $result = $pipeline->handle($builder, fn ($builder) => $builder);

        expect($result->query)->toBe('original query');
    });

    it('should handle null search value', function () {
        $component = new class() extends PowerGridComponent
        {
            public string $search = '';
        };

        $builder = new ScoutBuilder(new Dish(), '');
        $pipeline = new Search($component);

        $result = $pipeline->handle($builder, fn ($builder) => $builder);

        expect($result->query)->toBe('');
    });

    it('should prepend search to existing query', function () {
        $component = new class() extends PowerGridComponent
        {
            public string $search = 'pizza';
        };

        $builder = new ScoutBuilder(new Dish(), 'pasta');
        $pipeline = new Search($component);

        $result = $pipeline->handle($builder, fn ($builder) => $builder);

        expect($result->query)->toBe('pizza,pasta');
    });
});

describe('Scout Filters Pipeline', function () {
    it('should apply filters to builder when filters are provided', function () {
        $component = new class() extends PowerGridComponent
        {
            public array $filters = [
                'select' => [
                    'category_id' => '1',
                    'status' => 'active',
                ],
            ];

            public function filters(): array
            {
                return [
                    Filter::select('category_id'),
                    Filter::select('status'),
                ];
            }
        };

        $builder = new ScoutBuilder(new Dish(), '');
        $pipeline = new Filters($component);

        $result = $pipeline->handle($builder, fn ($builder) => $builder);

        expect($result->wheres)->toHaveCount(2)
            ->and($result->wheres['category_id'])->toBe('1')
            ->and($result->wheres['status'])->toBe('active');
    });

    it('should not modify builder when filters are empty', function () {
        $component = new class() extends PowerGridComponent
        {
            public array $filters = [];
        };

        $builder = new ScoutBuilder(new Dish(), '');
        $pipeline = new Filters($component);

        $result = $pipeline->handle($builder, fn ($builder) => $builder);

        expect($result->wheres)->toBeEmpty();
    });

    it('should only apply declared filters', function () {
        $component = new class() extends PowerGridComponent
        {
            public array $filters = [
                'select' => ['category_id' => '2'],
                'input_text' => ['name' => 'Pizza'],
            ];

            public function filters(): array
            {
                return [Filter::inputText('name')];
            }
        };

        $builder = (new ScoutBuilder(new Dish(), ''))->where('category_id', 1);
        $pipeline = new Filters($component);

        $result = $pipeline->handle($builder, fn ($builder) => $builder);

        expect($result->wheres)->toBe(['category_id' => 1, 'name' => 'Pizza']);
    });

    it('should send values in the form the engine expects', function (string $engine, string $value, string $sent) {
        $component = new class() extends PowerGridComponent
        {
            public function filters(): array
            {
                return [Filter::inputText('name')];
            }
        };
        $component->filters = ['input_text' => ['name' => $value]];

        $model = new class() extends Dish
        {
            public static string $engine;

            public function searchableUsing(): Engine
            {
                return (new ReflectionClass(self::$engine))->newInstanceWithoutConstructor();
            }
        };
        $model::$engine = $engine;

        $result = (new Filters($component))->handle(new ScoutBuilder($model, ''), fn ($builder) => $builder);

        expect($result->wheres)->toBe(['name' => $sent]);
    })->with([
        'Typesense, one word' => [TypesenseEngine::class, 'Pastel', 'Pastel'],
        'Typesense, number' => [TypesenseEngine::class, '-10.5', '-10.5'],
        'Typesense, free text' => [TypesenseEngine::class, 'Pastel de Nata (2)', '`Pastel de Nata (2)`'],
        'Typesense, text with a backtick' => [TypesenseEngine::class, 'Pastel ` Nata', '`Pastel  Nata`'],
        'other engine' => [NullEngine::class, 'Pastel de Nata (2)', 'Pastel de Nata (2)'],
    ]);

    it('should apply the filters with the datasource', function () {
        $component = new class() extends PowerGridComponent
        {
            public array $filters = ['select' => ['category_id' => '2']];

            public function filters(): array
            {
                return [Filter::select('category_id')];
            }
        };

        $builder = (new ScoutBuilder(new Dish(), ''))->where('category_id', 1);
        $result = (new Filters($component))->handle($builder, fn ($builder) => $builder);

        expect($result->wheres)->toBe(['category_id' => 1]);
    });

    it('should send filter values to Meilisearch', function () {
        $component = new class() extends PowerGridComponent
        {
            public array $filters = ['input_text' => ['name' => 'a "b" c']];

            public function filters(): array
            {
                return [Filter::inputText('name')];
            }
        };

        $engine = (new ReflectionClass(MeilisearchEngine::class))->newInstanceWithoutConstructor();

        $model = new class() extends Dish
        {
            public static Engine $engine;

            public function searchableUsing(): Engine
            {
                return self::$engine;
            }
        };
        $model::$engine = $engine;

        $builder = (new Filters($component))->handle(new ScoutBuilder($model, ''), fn ($builder) => $builder);

        expect((new ReflectionMethod($engine, 'filters'))->invoke($engine, $builder))->toBe('name="a \\"b\\" c"');
    });

    it('should handle multiple filter types', function () {
        $component = new class() extends PowerGridComponent
        {
            public array $filters = [
                'select' => ['category_id' => '1'],
                'input_text' => ['name' => 'Pizza'],
                'number' => ['price' => '10'],
            ];

            public function filters(): array
            {
                return [
                    Filter::select('category_id'),
                    Filter::inputText('name'),
                    Filter::number('price'),
                ];
            }
        };

        $builder = new ScoutBuilder(new Dish(), '');
        $pipeline = new Filters($component);

        $result = $pipeline->handle($builder, fn ($builder) => $builder);

        expect($result->wheres)->toHaveCount(3)
            ->and($result->wheres['category_id'])->toBe('1')
            ->and($result->wheres['name'])->toBe('Pizza')
            ->and($result->wheres['price'])->toBe('10');
    });

    it('should handle nested filter arrays', function () {
        $component = new class() extends PowerGridComponent
        {
            public array $filters = [
                'select' => [
                    'field1' => 'value1',
                ],
                'input_text' => [
                    'field2' => 'value2',
                ],
            ];

            public function filters(): array
            {
                return [
                    Filter::select('field1'),
                    Filter::inputText('field2'),
                ];
            }
        };

        $builder = new ScoutBuilder(new Dish(), '');
        $pipeline = new Filters($component);

        $result = $pipeline->handle($builder, fn ($builder) => $builder);

        expect($result->wheres)->toHaveCount(2)
            ->and($result->wheres['field1'])->toBe('value1')
            ->and($result->wheres['field2'])->toBe('value2');
    });
});

describe('Scout Sorting Pipeline', function () {
    it('should apply single sort to builder', function () {
        $component = new class() extends PowerGridComponent
        {
            public string $sortField = 'name';

            public string $sortDirection = 'asc';

            public bool $multiSort = false;
        };

        $builder = new ScoutBuilder(new Dish(), '');
        $pipeline = new Sorting($component);

        $result = $pipeline->handle($builder, fn ($builder) => $builder);

        $reflection = new ReflectionClass($result);
        $ordersProperty = $reflection->getProperty('orders');
        $ordersProperty->setAccessible(true);
        $orders = $ordersProperty->getValue($result);

        expect($orders)->toHaveCount(1)
            ->and($orders[0])->toBe(['column' => 'name', 'direction' => 'asc']);
    });

    it('should apply multiple sorts when multiSort is enabled', function () {
        $component = new class() extends PowerGridComponent
        {
            public string $sortField = 'name';

            public string $sortDirection = 'asc';

            public bool $multiSort = true;

            public array $sortArray = [
                'name' => 'asc',
                'price' => 'desc',
                'category_id' => 'asc',
            ];
        };

        $builder = new ScoutBuilder(new Dish(), '');
        $pipeline = new Sorting($component);

        $result = $pipeline->handle($builder, fn ($builder) => $builder);

        $reflection = new ReflectionClass($result);
        $ordersProperty = $reflection->getProperty('orders');
        $orders = $ordersProperty->getValue($result);

        expect($orders)->toHaveCount(3)
            ->and($orders[0])->toBe(['column' => 'name', 'direction' => 'asc'])
            ->and($orders[1])->toBe(['column' => 'price', 'direction' => 'desc'])
            ->and($orders[2])->toBe(['column' => 'category_id', 'direction' => 'asc']);
    });

    it('should sort by the columns of the table', function (string $sortField, bool $multiSort, array $expected) {
        $component = new class() extends PowerGridComponent
        {
            public function columns(): array
            {
                return [
                    Column::make('Name', 'name'),
                    Column::make('Price', 'price_formatted', 'price'),
                ];
            }
        };
        $component->multiSort = $multiSort;
        $component->sortField = $sortField;
        $component->sortArray = [$sortField => 'desc'];
        $component->sortDirection = 'desc';

        $builder = (new Sorting($component))->handle(new ScoutBuilder(new Dish(), ''), fn ($builder) => $builder);

        expect(array_column($builder->orders, 'column'))->toBe($expected);
    })->with([
        'field' => ['name', false, ['name']],
        'field, multi sort' => ['name', true, ['name']],
        'data field' => ['price', false, ['price']],
        'default of the component' => ['id', false, ['id']],
        'other' => ['stored_at', false, []],
        'other, multi sort' => ['stored_at', true, []],
        'two columns in one' => ['name,price', false, []],
    ]);

    it('should not modify builder when sortField is blank', function () {
        $component = new class() extends PowerGridComponent
        {
            public string $sortField = '';

            public string $sortDirection = '';

            public bool $multiSort = false;
        };

        $builder = new ScoutBuilder(new Dish(), '');
        $pipeline = new Sorting($component);

        $result = $pipeline->handle($builder, fn ($builder) => $builder);

        $reflection = new ReflectionClass($result);
        $ordersProperty = $reflection->getProperty('orders');
        $orders = $ordersProperty->getValue($result);

        expect($orders)->toBeEmpty();
    });

    it('should handle descending sort direction', function () {
        $component = new class() extends PowerGridComponent
        {
            public string $sortField = 'created_at';

            public string $sortDirection = 'desc';

            public bool $multiSort = false;
        };

        $builder = new ScoutBuilder(new Dish(), '');
        $pipeline = new Sorting($component);

        $result = $pipeline->handle($builder, fn ($builder) => $builder);

        $reflection = new ReflectionClass($result);
        $ordersProperty = $reflection->getProperty('orders');
        $orders = $ordersProperty->getValue($result);

        expect($orders)->toHaveCount(1)
            ->and($orders[0])->toBe(['column' => 'created_at', 'direction' => 'desc']);
    });

    it('should prioritize multiSort over single sort', function () {
        $component = new class() extends PowerGridComponent
        {
            public string $sortField = 'name';

            public string $sortDirection = 'asc';

            public bool $multiSort = true;

            public array $sortArray = [
                'price' => 'desc',
                'category_id' => 'asc',
            ];
        };

        $builder = new ScoutBuilder(new Dish(), '');
        $pipeline = new Sorting($component);

        $result = $pipeline->handle($builder, fn ($builder) => $builder);

        $reflection = new ReflectionClass($result);
        $ordersProperty = $reflection->getProperty('orders');
        $orders = $ordersProperty->getValue($result);

        expect($orders)->toHaveCount(2)
            ->and($orders[0])->toBe(['column' => 'price', 'direction' => 'desc'])
            ->and($orders[1])->toBe(['column' => 'category_id', 'direction' => 'asc']);
    });
});

describe('Scout Pipeline Integration', function () {
    it('should apply all pipelines in sequence', function () {
        $component = new class() extends PowerGridComponent
        {
            public string $search = 'pizza';

            public array $filters = [
                'select' => ['category_id' => '1'],
            ];

            public function filters(): array
            {
                return [
                    Filter::select('category_id'),
                ];
            }

            public string $sortField = 'name';

            public string $sortDirection = 'asc';

            public bool $multiSort = false;
        };

        $builder = new ScoutBuilder(new Dish(), '');

        $searchPipeline = new Search($component);
        $builder = $searchPipeline->handle($builder, fn ($builder) => $builder);

        $filtersPipeline = new Filters($component);
        $builder = $filtersPipeline->handle($builder, fn ($builder) => $builder);

        $sortingPipeline = new Sorting($component);
        $builder = $sortingPipeline->handle($builder, fn ($builder) => $builder);

        $reflection = new ReflectionClass($builder);
        $ordersProperty = $reflection->getProperty('orders');
        $orders = $ordersProperty->getValue($builder);

        expect($builder->query)->toBe('pizza')
            ->and($builder->wheres)->toHaveCount(1)
            ->and($builder->wheres['category_id'])->toBe('1')
            ->and($orders)->toHaveCount(1)
            ->and($orders[0])->toBe(['column' => 'name', 'direction' => 'asc']);
    });
});
