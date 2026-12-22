<?php

use Livewire\Livewire;
use PowerComponents\LivewirePowerGrid\{Column, PowerGridComponent, PowerGridFields};
use PowerComponents\LivewirePowerGrid\Facades\PowerGrid;

function rowUrlTable(?Closure $url): string
{
    $component = new class() extends PowerGridComponent
    {
        public string $tableName = 'row-url-table';

        public static ?Closure $url = null;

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
