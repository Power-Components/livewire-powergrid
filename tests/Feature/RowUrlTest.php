<?php

use Livewire\Livewire;
use PowerComponents\LivewirePowerGrid\{Column, PowerGridComponent, PowerGridFields};
use PowerComponents\LivewirePowerGrid\Facades\PowerGrid;

function rowUrlTable(?Closure $url, bool $detail = false): string
{
    $component = new class() extends PowerGridComponent
    {
        public string $tableName = 'row-url-table';

        public static ?Closure $url = null;

        public static bool $detail = false;

        public function setUp(): array
        {
            return self::$detail ? [PowerGrid::detail()->view('livewire-powergrid::tests.detail')] : [];
        }

        public function datasource()
        {
            return collect([['id' => 1, 'name' => 'Ana'], ['id' => 2, 'name' => 'Bia']]);
        }

        public function fields(): PowerGridFields
        {
            return PowerGrid::fields()->add('id')->add('name');
        }

        public function columns(): array
        {
            return [Column::make('Name', 'name')];
        }

        public function rowUrl(object $row): ?string
        {
            return self::$url ? (self::$url)($row) : null;
        }
    };

    $component::$url = $url;
    $component::$detail = $detail;

    return $component::class;
}

it('leaves rows inert by default', function () {
    Livewire::test(rowUrlTable(null))
        ->assertDontSeeHtml('x-pg-row-link')
        ->assertDontSeeHtml('data-pg-row-url');
});

it('makes each row a focusable link to its rowUrl', function () {
    Livewire::test(rowUrlTable(fn (object $row) => '/people/'.$row->id))
        ->assertSeeHtml('data-pg-row-url="/people/1"')
        ->assertSeeHtml('data-pg-row-url="/people/2"')
        ->assertSeeHtml('x-pg-row-link')
        ->assertSeeHtml('tabindex="0"')
        ->assertSeeHtml('cursor-pointer');
});

it('links only the rows that return a url, and escapes it', function () {
    Livewire::test(rowUrlTable(fn (object $row) => $row->id === 1 ? '/a?x="1"&y=<b>' : null))
        ->assertSeeHtml('data-pg-row-url="/a?x=&quot;1&quot;&amp;y=&lt;b&gt;"')
        ->assertDontSeeHtml('data-pg-row-url="/people');
});

it('leaves a row inert when its url has another scheme', function (string $url) {
    Livewire::test(rowUrlTable(fn (object $row) => $row->id === 1 ? $url : 'https://example.com/people/2'))
        ->assertSeeHtml('data-pg-row-url="https://example.com/people/2"')
        ->assertDontSeeHtml('data-pg-row-url="'.e($url).'"');

    expect(substr_count(Livewire::test(rowUrlTable(fn () => $url))->html(), 'x-pg-row-link'))->toBe(0);
})->with([
    'javascript' => ['JavaScript:alert(1)'],
    'data' => [' data:text/html,<script>alert(1)</script>'],
]);

it('does not style the detail row as a link', function () {
    $html = Livewire::test(rowUrlTable(fn (object $row) => '/people/'.$row->id, detail: true))
        ->call('toggleDetail', '1')
        ->html();

    preg_match('/<tr[^>]*wire:key="powergrid-detail-1"[^>]*class="([^"]*)"/', $html, $detail);
    preg_match('/<tr[^>]*data-pg-row-id="1"[^>]*>/', $html, $row);

    expect($detail[1] ?? null)->not->toBeNull()->not->toContain('cursor-pointer')
        ->and($row[0])->toContain('cursor-pointer');
});
