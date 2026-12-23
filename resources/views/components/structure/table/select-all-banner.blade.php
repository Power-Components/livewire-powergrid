@props([
    '__partial' => null,
])

@php
    $__partial = $__partial ?? $this;
    $records = $__partial->records;
    $total = is_object($records) && method_exists($records, 'total') ? (int) $records->total() : null;
    $allSelected = $__partial->allRecordsSelected();
    $hasOtherPages = $total !== null
        ? $total > count($records)
        : is_object($records)
            && ((method_exists($records, 'hasMorePages') && $records->hasMorePages())
                || (method_exists($records, 'onFirstPage') && ! $records->onFirstPage()));
@endphp

{{-- Only when there is more than this page to select. --}}
@if ($hasOtherPages)
    <tr
        wire:key="pg-select-all-{{ $__partial->tableName }}"
        x-cloak
        x-show="$wire.checkboxAll || $wire.selectedAllRecords"
        class="{{ theme('table.select_all.tr') }}"
    >
        <td
            colspan="999"
            role="status"
            class="{{ theme('table.select_all.td') }}"
        >
            <span x-show="!$wire.selectedAllRecords">
                @lang('livewire-powergrid::datatable.selection.page_selected')
                <button
                    type="button"
                    wire:click="selectAllRecords"
                    class="{{ theme('table.select_all.button') }}"
                >
                    {{ $total === null
                        ? __('livewire-powergrid::datatable.selection.select_all_matching')
                        : __('livewire-powergrid::datatable.selection.select_all', ['total' => number_format($total)]) }}
                </button>
            </span>
            <span x-show="$wire.selectedAllRecords">
                {{ __('livewire-powergrid::datatable.selection.all_selected', ['total' => number_format($__partial->selectedAllCount)]) }}
                <button
                    type="button"
                    wire:click="clearSelection"
                    class="{{ theme('table.select_all.button') }}"
                >
                    @lang('livewire-powergrid::datatable.selection.clear')
                </button>
            </span>
        </td>
    </tr>
@endif
