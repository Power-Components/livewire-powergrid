<?php

use Illuminate\Support\Collection;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use PowerComponents\LivewirePowerGrid\{Column, PowerGridComponent, PowerGridFields};
use PowerComponents\LivewirePowerGrid\Facades\PowerGrid;

function virtualScrollTable(bool $virtual = true, array $with = [], string $groupBy = ''): Testable
{
    $component = new class() extends PowerGridComponent
    {
        public string $tableName = 'virtual-scroll-table';

        public bool $virtual = true;

        /** @var list<string> */
        public array $with = [];

        public function setUp(): array
        {
            $this->showCheckBox();

            $footer = PowerGrid::footer()->showPerPage(10)->showRecordCount(in_array('min', $this->with) ? 'min' : 'full');

            return array_values(array_filter([
                PowerGrid::header()->showSearchInput(),
                in_array('cursor', $this->with) ? $footer->cursorPagination() : $footer,
                $this->virtual ? PowerGrid::virtualScroll('400px') : null,
                in_array('detail', $this->with) ? PowerGrid::detail()->view('livewire-powergrid::tests.detail') : null,
                in_array('responsive', $this->with) ? PowerGrid::responsive() : null,
            ]));
        }

        public function datasource(): Collection
        {
            return Collection::times(500, fn (int $i) => ['id' => $i, 'name' => 'Row '.$i]);
        }

        public function fields(): PowerGridFields
        {
            return PowerGrid::fields()->add('id')->add('name');
        }

        public function columns(): array
        {
            return [Column::make('Id', 'id')->sortable(), Column::make('Name', 'name')->searchable()->sortable()];
        }
    };

    return Livewire::test($component::class, ['virtual' => $virtual, 'with' => $with, 'groupBy' => $groupBy]);
}

/** @return array{ids: list<int>, spacers: list<int>, offset: ?int, total: ?int, query: ?string} */
function renderedWindow(Testable $test): array
{
    $html = $test->html();

    preg_match_all('/data-pg-row-id="(\d+)"/', $html, $ids);
    preg_match_all('/var\(--pg-spacer-row, \d+px\) \* (\d+)\)/', $html, $spacers);
    $attribute = fn (string $name): ?string => preg_match("/data-pg-{$name}=\"([^\"]*)\"/", $html, $match) ? $match[1] : null;

    return [
        'ids' => array_map(intval(...), $ids[1]),
        'spacers' => array_map(intval(...), $spacers[1]),
        'offset' => ($offset = $attribute('offset')) === null ? null : (int) $offset,
        'total' => ($total = $attribute('total')) === null ? null : (int) $total,
        'query' => $attribute('query'),
    ];
}

it('renders the first rows and reserves the height of the others', function () {
    $test = virtualScrollTable();
    $window = renderedWindow($test);

    expect($window['ids'])->toBe(range(1, 60))
        ->and($window['spacers'])->toBe([0, 440])
        ->and($window['total'])->toBe(500);

    $test->assertSeeHtml('x-data="pgVirtualScroll"')
        ->assertSeeHtml('max-height: 400px')
        ->assertSeeHtml('aria-rowindex="2"')
        ->assertDontSeeHtml('setUp.footer.perPage')
        ->assertDontSeeHtml('aria-label="Pagination Navigation"');
});

it('renders the rows the browser asks for and keeps them on the next request', function () {
    $test = virtualScrollTable()->call('showRows', 3, 80);
    $window = renderedWindow($test);

    expect($window['ids'])->toBe(range(161, 240))
        ->and($window['spacers'])->toBe([160, 260])
        ->and($window['offset'])->toBe(160);

    $window = renderedWindow($test->call('sortBy', 'id', 'desc'));

    expect($window['ids'])->toHaveCount(80)
        ->and($window['offset'])->toBe(160);
});

it('tells the browser max_per_page and never renders more rows', function () {
    config()->set('livewire-powergrid.max_per_page', 100);

    $test = virtualScrollTable()->assertSeeHtml('data-pg-max="100"')->call('showRows', 1, 1_000_000);

    expect(renderedWindow($test)['ids'])->toHaveCount(100);
});

it('goes back to the first rows when the search changes', function () {
    $test = virtualScrollTable()->call('showRows', 3, 80);
    $before = renderedWindow($test)['query'];
    $window = renderedWindow($test->set('search', 'Row 49'));

    expect($window['offset'])->toBe(0)
        ->and($window['total'])->toBe(11)
        ->and($window['spacers'])->toBe([0, 0])
        ->and($window['query'])->not->toBe($before);
});

it('ticks the rows of each window after selecting all records', function () {
    virtualScrollTable()
        ->call('selectAllRecords')
        ->call('showRows', 3, 80)
        ->assertSet('selectedAllRecords', true)
        ->assertSet('checkboxValues', fn (array $values) => in_array('161', $values, true) && in_array('240', $values, true));
});

it('still knows the total when the footer asks for the short record count', function () {
    expect(renderedWindow(virtualScrollTable(with: ['min']))['total'])->toBe(500);
});

it('keeps the page out of the address bar', function (bool $virtual) {
    expect(array_key_exists('paginators.page', virtualScrollTable($virtual)->effects['url'] ?? []))->toBe(! $virtual);
})->with(['virtual' => true, 'paginated' => false]);

it('leaves other tables paginated', function () {
    $test = virtualScrollTable(virtual: false)->call('showRows', 3, 80);

    expect(renderedWindow($test)['offset'])->toBeNull()
        ->and(renderedWindow(virtualScrollTable(virtual: false))['ids'])->toBe(range(1, 10));
});

it('refuses features that change the height of a row or hide the total', function (array $with, string $groupBy, string $feature) {
    expect(fn () => virtualScrollTable(with: $with, groupBy: $groupBy))->toThrow($feature);
})->with([
    'detail' => [['detail'], '', 'detail()'],
    'responsive' => [['responsive'], '', 'responsive()'],
    'cursor pagination' => [['cursor'], '', 'cursorPagination()'],
    'row grouping' => [[], 'name', 'groupBy'],
]);
