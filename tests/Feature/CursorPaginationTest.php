<?php

use Illuminate\Pagination\Cursor;
use Livewire\Livewire;
use PowerComponents\LivewirePowerGrid\{Column, PowerGridComponent, PowerGridFields};
use PowerComponents\LivewirePowerGrid\Facades\PowerGrid;
use PowerComponents\LivewirePowerGrid\Tests\Concerns\Models\Dish;

function cursorComponent(): string
{
    $component = new class() extends PowerGridComponent
    {
        public string $tableName = 'test-cursor';

        public string $sortField = 'price';

        public function setUp(): array
        {
            return [
                PowerGrid::footer()->showPerPage(2, [2])->showRecordCount()->cursorPagination(),
            ];
        }

        public function datasource()
        {
            return Dish::query();
        }

        public function fields(): PowerGridFields
        {
            return PowerGrid::fields()->add('id')->add('name')->add('price');
        }

        public function columns(): array
        {
            return [
                Column::make('Id', 'id'),
                Column::make('Name', 'name')->sortable(),
                Column::make('Price', 'price')->sortable(),
            ];
        }
    };

    return $component::class;
}

beforeEach(function () {
    Dish::query()->forceDelete();

    // Two dishes share a price: the primary key breaks the tie, so no row repeats or goes missing.
    foreach ([['Coxinha', 8], ['Pastel', 10], ['Sushi', 10], ['Pizza', 45], ['Ramen', 50]] as [$name, $price]) {
        Dish::create(['name' => $name, 'price' => $price, 'in_stock' => true, 'category_id' => 1, 'calories' => 100, 'diet' => 1, 'stored_at' => '1', 'produced_at' => '2026-01-01']);
    }
});

it('pages through the rows by cursor', function () {
    $component = Livewire::test(cursorComponent());
    $seen = [];

    for ($guard = 0; $guard < 5; $guard++) {
        $html = $component->html();

        expect($html)->not->toContain('class="font-semibold total"');

        preg_match_all('/<div>(Coxinha|Pastel|Sushi|Pizza|Ramen)<\/div>/', $html, $rows);
        $seen = [...$seen, ...$rows[1]];

        preg_match_all("/setPage\\('([^']+)','page'\\)/", $html, $links);
        $next = collect($links[1])->first(fn (string $encoded) => Cursor::fromEncoded($encoded)?->pointsToNextItems());

        if ($next === null) {
            break;
        }

        $component->call('setPage', $next, 'page');
    }

    expect($seen)->toBe(['Coxinha', 'Pastel', 'Sushi', 'Pizza', 'Ramen']);
});

it('renders cursor links instead of page numbers', function () {
    $html = Livewire::test(cursorComponent())->html();

    expect($html)
        ->toMatch("/wire:click=\"setPage\\('[^']+','page'\\)\"/")
        ->not->toContain('gotoPage(');
});

it('starts over from the first page when the sort changes', function () {
    $component = Livewire::test(cursorComponent());

    preg_match("/setPage\\('([^']+)','page'\\)/", $component->html(), $next);
    $component->call('setPage', $next[1], 'page')->call('sortBy', 'name');

    preg_match_all('/<div>(Coxinha|Pastel|Sushi|Pizza|Ramen)<\/div>/', $component->html(), $rows);

    preg_match("/setPage\\('([^']+)','page'\\)/", $component->html(), $next);

    expect($rows[1])->toBe(['Coxinha', 'Pastel'])
        ->and(Cursor::fromEncoded($next[1])?->toArray())->toHaveKey('name');
});

it('walks back to the first rows with the previous cursor', function () {
    $component = Livewire::test(cursorComponent());

    $link = function (bool $next) use ($component): ?string {
        preg_match_all("/setPage\\('([^']*)','page'\\)/", $component->html(), $links);

        return collect($links[1])->first(fn (string $encoded) => Cursor::fromEncoded($encoded)?->pointsToNextItems() === $next);
    };

    $component->call('setPage', $link(true), 'page')->call('setPage', $link(false), 'page');

    preg_match_all('/<div>(Coxinha|Pastel|Sushi|Pizza|Ramen)<\/div>/', $component->html(), $rows);

    expect($rows[1])->toBe(['Coxinha', 'Pastel'])
        ->and($link(false))->toBeNull()
        ->and($component->html())->toContain('disabled');
});
