<?php

use PowerComponents\LivewirePowerGrid\{Column, PowerGridComponent, PowerGridFields};
use PowerComponents\LivewirePowerGrid\Facades\PowerGrid;
use PowerComponents\LivewirePowerGrid\Themes\{Bootstrap5, DaisyUI, Tailwind};

use function PowerComponents\LivewirePowerGrid\Tests\Plugins\livewire;

it('renders an editable cell whose value is null without a deprecation', function (string $theme) {
    config(['livewire-powergrid.theme' => $theme]);

    $component = new class() extends PowerGridComponent
    {
        public string $tableName = 'testing-edit-on-click-null';

        public function datasource()
        {
            return collect([['id' => 1, 'nickname' => null]]);
        }

        public function fields(): PowerGridFields
        {
            return PowerGrid::fields()->add('id')->add('nickname');
        }

        public function columns(): array
        {
            return [Column::make('ID', 'id'), Column::make('Nickname', 'nickname')->editOnClick(true)];
        }
    };

    $deprecations = [];
    set_error_handler(function (int $level, string $message) use (&$deprecations) {
        if (str_contains($message, 'html_entity_decode')) {
            $deprecations[] = $message;
        }

        return true;
    }, E_DEPRECATED);

    try {
        livewire($component::class)->assertSeeHtml('x-data="pgEditable(');
    } finally {
        restore_error_handler();
    }

    expect($deprecations)->toBe([]);
})->with([
    'tailwind' => [Tailwind::class],
    'bootstrap' => [Bootstrap5::class],
    'daisyui' => [DaisyUI::class],
]);
