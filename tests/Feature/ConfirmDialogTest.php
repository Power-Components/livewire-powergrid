<?php

use Livewire\Livewire;
use PowerComponents\LivewirePowerGrid\{Button, Column, PowerGridComponent, PowerGridFields};
use PowerComponents\LivewirePowerGrid\Facades\PowerGrid;

it('renders one themed confirm dialog per table, and keeps wire:confirm as the fallback', function () {
    $component = new class() extends PowerGridComponent
    {
        public string $tableName = 'confirm-dialog-table';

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
            return [
                Button::add('delete')->slot('Delete')->confirm('Delete "it"?')->dispatch('delete', ['id' => $row->id]),
                Button::add('wipe')->slot('Wipe')->confirmPrompt('Type it', 'WIPE', danger: true)->dispatch('wipe', ['id' => $row->id]),
            ];
        }
    };

    $html = Livewire::test($component::class)->html();

    expect(substr_count($html, '<dialog'))->toBe(1)
        ->and($html)->toContain('data-pg-confirm-message')
        ->toContain('>Cancel</button>')
        ->toContain('>Confirm</button>')
        ->toContain('wire:confirm="Delete &quot;it&quot;?"')
        ->toContain('wire:confirm.prompt="Type it | WIPE"')
        ->toContain('data-danger-class="rounded-md bg-red-600')
        ->toContain('aria-labelledby="pg-confirm-message-confirm-dialog-table"')
        ->toContain('data-pg-confirm-cancel')
        // Only the two "Wipe" buttons opt in.
        ->and(substr_count($html, 'data-pg-confirm-danger="true"'))->toBe(2);
});
