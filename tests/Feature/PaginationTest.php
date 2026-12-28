<?php

use Livewire\Livewire;
use PowerComponents\LivewirePowerGrid\{Column, PowerGridComponent, PowerGridFields};
use PowerComponents\LivewirePowerGrid\Facades\PowerGrid;

it('properly displays record count and navigates', function () {
    $component = new class() extends PowerGridComponent
    {
        public string $tableName = 'test-pagination';

        public function datasource()
        {
            $data = [];
            for ($i = 1; $i <= 15; $i++) {
                $data[] = ['id' => $i, 'name' => 'Dish-Item-'.str_pad($i, 2, '0', STR_PAD_LEFT)];
            }

            return collect($data);
        }

        public function setUp(): array
        {
            return [
                PowerGrid::footer()
                    ->showPerPage(10)
                    ->showRecordCount(),
            ];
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
            ];
        }
    };

    Livewire::test($component::class)
        ->assertSeeInOrder(['Showing', '1', 'to', '10', 'of', '15', 'Results'])
        ->set('setUp.footer.perPage', 25)
        ->assertSee('Dish-Item-15')
        ->set('setUp.footer.perPage', 0)
        ->assertSeeInOrder(['1', '15'])
        ->assertSee('Dish-Item-15')
        ->set('setUp.footer.perPage', 10)
        ->assertSee('Dish-Item-01')
        ->assertDontSee('Dish-Item-11')
        ->call('nextPage')
        ->assertSee('Dish-Item-11')
        ->assertDontSee('Dish-Item-01')
        ->call('previousPage')
        ->assertSee('Dish-Item-01')
        ->assertDontSee('Dish-Item-11')
        ->call('gotoPage', 2)
        ->assertSee('Dish-Item-11')
        ->assertDontSee('Dish-Item-01');
});

it('returns to the first page when the rows per page change', function (string $pageName) {
    $component = new class() extends PowerGridComponent
    {
        public string $tableName = 'test-per-page-reset';

        public string $testPageName = 'page';

        public function datasource()
        {
            return collect(range(1, 30))->map(fn (int $i) => [
                'id' => $i,
                'name' => 'Dish-Item-'.str_pad((string) $i, 2, '0', STR_PAD_LEFT),
            ]);
        }

        public function setUp(): array
        {
            return [
                PowerGrid::footer()
                    ->showPerPage(10)
                    ->pageName($this->testPageName),
            ];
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
                Column::make('Name', 'name'),
            ];
        }
    };

    Livewire::test($component::class, ['testPageName' => $pageName])
        ->call('gotoPage', 3, $pageName)
        ->assertSee('Dish-Item-21')
        ->assertDontSee('Dish-Item-01')
        ->set('setUp.footer.perPage', 50)
        ->assertSet("paginators.{$pageName}", 1)
        ->assertSee('Dish-Item-01')
        ->assertSee('Dish-Item-30');
})->with([
    'default page name' => ['page'],
    'custom page name' => ['dishesPage'],
]);

it('renders the configured record count mode', function (string $mode, array $expected) {
    $component = new class() extends PowerGridComponent
    {
        public string $tableName = 'test-record-count';

        public string $recordCountMode = 'full';

        public function datasource()
        {
            $data = [];
            for ($i = 1; $i <= 15; $i++) {
                $data[] = ['id' => $i, 'name' => 'Dish-Item-'.str_pad($i, 2, '0', STR_PAD_LEFT)];
            }

            return collect($data);
        }

        public function setUp(): array
        {
            return [
                PowerGrid::footer()
                    ->showPerPage(10)
                    ->showRecordCount($this->recordCountMode),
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
            ];
        }
    };

    Livewire::test($component::class, ['recordCountMode' => $mode])
        ->assertSeeInOrder($expected);
})->with([
    'full' => ['full', ['Showing', '1', 'to', '10', 'of', '15', 'Results']],
    'short' => ['short', ['1', '-', '10', '|', '15']],
    'min' => ['min', ['1', '10']],
]);

it('sanitizes pageName', function (string $pageNameCandidate, string $result) {
    $component = new class() extends PowerGridComponent
    {
        public string $tableName = 'test-pagename';

        public string $pageNameCandidate = '';

        public function datasource()
        {
            $data = [];
            for ($i = 1; $i <= 10; $i++) {
                $data[] = ['id' => $i, 'name' => 'Dish '.$i];
            }

            return collect($data);
        }

        public function setUp(): array
        {
            return [
                PowerGrid::footer()
                    ->showPerPage(5)
                    ->pageName($this->pageNameCandidate),
            ];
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
            ];
        }
    };

    Livewire::test($component::class, ['pageNameCandidate' => $pageNameCandidate])
        ->assertSeeHtml("gotoPage(2, '{$result}')");
})->with([
    'some invalid characters' => ['customPage12Ντόναλντ34', 'customPage1234'],
    'only invalid characters' => ['Ντόναλντ', 'page'],
    'empty page name' => ['', 'page'],
]);

it('applies livewire-powergrid.max_per_page to the rows fetched', function (int $max, int $perPage, int $expectedLastRow) {
    config(['livewire-powergrid.max_per_page' => $max, 'turbine.max_per_page' => 777]);

    $component = new class() extends PowerGridComponent
    {
        public string $tableName = 'test-max-per-page';

        public static int $perPage = 10;

        public function datasource()
        {
            return collect(range(1, 1500))->map(fn ($i) => ['id' => $i, 'name' => 'row-'.$i.'-end']);
        }

        public function setUp(): array
        {
            return [PowerGrid::footer()->showPerPage(self::$perPage, [self::$perPage])];
        }

        public function fields(): PowerGridFields
        {
            return PowerGrid::fields()->add('id')->add('name');
        }

        public function columns(): array
        {
            return [Column::make('Name', 'name')];
        }
    };

    $component::$perPage = $perPage;

    Livewire::test($component::class)
        ->assertSee('row-'.$expectedLastRow.'-end')
        ->assertDontSee('row-'.($expectedLastRow + 1).'-end');

    expect(config('turbine.max_per_page'))->toBe(777);
})->with([
    'caps below per page' => [50, 100, 50],
    'raised above 1000' => [5000, 1200, 1200],
    'zero disables the limit' => [0, 1200, 1200],
]);

it('keeps only the neighbour pages on narrow screens, so the last buttons stay reachable', function () {
    $component = new class() extends PowerGridComponent
    {
        public string $tableName = 'test-narrow-pagination';

        public function datasource()
        {
            return collect(range(1, 100))->map(fn (int $id) => ['id' => $id]);
        }

        public function setUp(): array
        {
            return [PowerGrid::footer()->showPerPage(10)->showRecordCount()];
        }

        public function fields(): PowerGridFields
        {
            return PowerGrid::fields()->add('id');
        }

        public function columns(): array
        {
            return [Column::make('Id', 'id')];
        }
    };

    $html = Livewire::test($component::class)->call('gotoPage', 5)->html();

    preg_match_all('/<a\s+class="([^"]*)"\s+wire:click="gotoPage\(\d+, \'page\'\)"\s*>(\d+)<\/a>/', $html, $links);

    expect(array_map(fn (string $class) => str_contains($class, 'max-md:hidden'), array_combine($links[2], $links[1])))
        ->toBe([3 => true, 4 => false, 6 => false, 7 => true]);
});
