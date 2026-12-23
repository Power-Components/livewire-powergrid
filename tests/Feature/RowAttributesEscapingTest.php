<?php

use Livewire\Livewire;
use PowerComponents\LivewirePowerGrid\Facades\{PowerGrid, Rule};
use PowerComponents\LivewirePowerGrid\{PowerGridComponent, PowerGridFields};
use PowerComponents\Turbine\Column;

it('escapes the row id and Rule::rows() attributes on the <tr>', function () {
    $html = Livewire::test((new class() extends PowerGridComponent
    {
        public string $tableName = 'row-attributes-escaping';

        public function datasource()
        {
            return collect([['id' => 'a"><script>alert(1)</script>', 'name' => 'x']]);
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

        public function actionRules($row): array
        {
            return [
                Rule::rows()->when(fn () => true)->setAttribute('class', 'pg-painted "><b>'),
                Rule::rows()->when(fn () => true)->setAttribute('data-note', '"><img src=x onerror=alert(2)>'),
            ];
        }
    })::class)->html();

    $escapedId = 'a&quot;&gt;&lt;script&gt;alert(1)&lt;/script&gt;';

    expect($html)
        ->toContain('data-pg-row-id="'.$escapedId.'"')
        ->toContain('wire:key="row-'.$escapedId.'"')
        ->toContain('data-note="&quot;&gt;&lt;img src=x onerror=alert(2)&gt;"')
        ->toContain('pg-painted &quot;&gt;&lt;b&gt;')
        ->not->toContain('<script>alert(1)')
        ->not->toContain('<img src=x')
        ->not->toContain('<b>');
});
