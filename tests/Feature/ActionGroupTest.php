<?php

use Livewire\Livewire;
use PowerComponents\LivewirePowerGrid\{Button, PowerGridComponent, PowerGridFields};
use PowerComponents\LivewirePowerGrid\Facades\{PowerGrid, Rule};
use PowerComponents\Turbine\Column;

function actionGroupTable(Closure $actions, ?Closure $rules = null, ?Closure $header = null): string
{
    $component = new class() extends PowerGridComponent
    {
        public string $tableName = 'action-group-table';

        public static ?Closure $actions = null;

        public static ?Closure $rules = null;

        public static ?Closure $header = null;

        public function datasource()
        {
            return collect([['id' => 1, 'name' => 'Alpha'], ['id' => 2, 'name' => 'Beta']]);
        }

        public function fields(): PowerGridFields
        {
            return PowerGrid::fields()->add('id')->add('name');
        }

        public function columns(): array
        {
            return [Column::make('Name', 'name'), Column::action('Actions')];
        }

        public function actions($row): array
        {
            return (self::$actions)($row);
        }

        public function actionRules($row): array
        {
            return self::$rules ? (self::$rules)($row) : [];
        }

        public function header(): array
        {
            return self::$header ? (self::$header)() : [];
        }
    };

    $component::$actions = $actions;
    $component::$rules = $rules;
    $component::$header = $header;

    return $component::class;
}

it('renders grouped buttons inside a menu next to the other buttons', function () {
    Livewire::test(actionGroupTable(fn ($row) => [
        Button::add('edit')->slot('Edit'),
        Button::group([
            Button::add('duplicate')->slot('Duplicate'),
            Button::add('archive')->slot('Archive'),
        ]),
    ]))
        ->assertSeeHtml('x-data="pgActionGroup"')
        ->assertSeeHtml('role="menu"')
        ->assertSeeHtml('aria-label="Actions"')
        ->assertSeeHtml('<path d="M10 3a1.5')
        ->assertSeeInOrder(['Edit', 'pgActionGroup', 'Duplicate', 'Archive']);
});

it('shows a label on the trigger when given one', function () {
    Livewire::test(actionGroupTable(fn ($row) => [
        Button::group([Button::add('duplicate')->slot('Duplicate')])->label('More'),
    ]))
        ->assertSeeHtml('<span>More</span>')
        ->assertDontSeeHtml('aria-label="Actions"');
});

it('drops hidden buttons, and the whole group when none is left', function () {
    Livewire::test(actionGroupTable(fn ($row) => [
        Button::group([
            Button::add('duplicate')->slot('Duplicate')->can($row->id === 1),
            Button::add('archive')->slot('Archive'),
        ]),
    ], fn ($row) => [
        Rule::button('archive')->when(fn ($row) => true)->hide(),
    ]))
        ->assertSee('Duplicate')
        ->assertDontSee('Archive')
        ->tap(function ($test) {
            // Row 2: duplicate is not allowed and archive is hidden by a rule, so no menu for it.
            expect(substr_count($test->html(), 'x-data="pgActionGroup"'))->toBe(1);
        });
});

it('renders a group returned by header() as a menu', function () {
    Livewire::test(actionGroupTable(fn ($row) => [], header: fn () => [
        Button::group([Button::add('export')->slot('Export all')])->label('Bulk'),
    ]))
        ->assertSeeHtml('x-data="pgActionGroup"')
        ->assertSeeHtml('<span>Bulk</span>')
        ->assertSee('Export all');
});

it('marks each grouped button as a menu item outside the tab order', function () {
    Livewire::test(actionGroupTable(fn ($row) => [
        Button::group([Button::add('duplicate')->slot('Duplicate')->id('duplicate-'.$row->id)]),
    ]))
        ->assertSeeHtml('<button id="duplicate-1" role="menuitem" tabindex="-1">Duplicate</button>');
});
