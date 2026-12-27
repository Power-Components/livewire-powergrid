@props([
    'checkbox' => null,
    'columns' => null,
    'actions' => null,
    'enabledFilters' => null,
    'inputTextOptions' => [],
    'tableName' => null,
    'filters' => [],
    'setUp' => null,
    '__partial' => null,
])

@php
    $__partial = $__partial ?? $this;
    $checkbox = $checkbox ?? $__partial->checkbox;
    $columns = $columns ?? $__partial->columns;
    $tableName = $tableName ?? $__partial->tableName;
    $filters = $filters ?? $__partial->filters;
    $setUp = $setUp ?? $__partial->setUp;
    $trClasses = Arr::toCssClasses([theme('table.layout.tr'), theme('table.body.tr.filters')]);
    $tdClasses = Arr::toCssClasses([theme('table.layout.td'), theme('table.body.td.filters')]);
@endphp
@if ($__partial->usesFilterInline())
    <tr
        class="{{ $trClasses }}"
        wire:key="pg-inline-filters-{{ $tableName }}"
        wire:partial.ignore="pg-inline-filters-{{ $tableName }}"
        data-pg-inline-filters
    >

        @if (data_get($setUp, 'detail.showCollapseIcon'))
            <td
                class="{{ $tdClasses }}"
            ></td>
        @endif
        @isset($setUp['responsive'])
            <td
                class="{{ $tdClasses }}"
            ></td>
        @endisset
        @if ($checkbox)
            <td
                class="{{ $tdClasses }}"
            ></td>
        @endif

        @foreach ($columns as $column)
            <td
                @class([
                    theme('table.layout.td'),
                    theme('table.body.td.filters'),
                ])
                wire:key="column-filter-{{ data_get($column, 'field') }}"
                data-column="{{ data_get($column, 'isAction') ? 'actions' : data_get($column, 'dataField', data_get($column, 'field')) }}"
                @style([
                    'display:none' => data_get($column, 'hidden') === true,
                ])
            >
                @include(theme_view('table.inline-filter'), [
                    'column' => $column,
                    'tableName' => $tableName,
                    'filters' => $filters,
                    '__partial' => $__partial,
                ])
            </td>
        @endforeach
        @if (isset($actions) && count($actions))
            <td colspan="{{ count($actions) }}"></td>
        @endif
    </tr>
@endif
