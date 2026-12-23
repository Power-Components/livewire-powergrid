@props([
    'column' => null,
    'tableName' => null,
    'filters' => null,
    '__partial' => null,
])

@php
    $__partial = $__partial ?? $this;
    $tableName = $tableName ?? $__partial->tableName;
    $filters = $filters ?? $__partial->filters;
    $field = data_get($column, 'field');
    $filterClass = str(data_get($column, 'filters.className'));

    // New options need a new element: select widgets are wire:ignore, and a plain select keeps the old choice by position.
    // Without depends() the options come blank after the first render, so the key must not follow them.
    $optionsKey = data_get($column, 'filters.depends')
        ? '-' . md5((string) json_encode(data_get($column, 'filters.dataSource')))
        : '';
@endphp
<div
    wire:key="filter-{{ $field }}{{ $optionsKey }}"
    wire:partial="pg-inline-filter-{{ $field }}-{{ $tableName }}"
>
    @if ($filterClass->contains('FilterMultiSelect'))
        <x-livewire-powergrid::inputs.select
            :table-name="$tableName"
            :title="data_get($column, 'title')"
            :filter="(array) data_get($column, 'filters')"
            :initial-values="data_get($filters, data_get($column, 'filters.field') . '.value')"
            :__partial="$__partial"
        />
    @elseif ($filterClass->contains(['FilterSelect', 'FilterEnumSelect']))
        @includeIf(theme_view('filter.select'), [
            'inline' => true,
            'filter' => (array) data_get($column, 'filters'),
            '__partial' => $__partial,
        ])
    @elseif ($filterClass->contains('FilterInputText'))
        @includeIf(theme_view('filter.input_text'), [
            'inline' => true,
            'filter' => (array) data_get($column, 'filters'),
            '__partial' => $__partial,
        ])
    @elseif ($filterClass->contains('FilterNumber'))
        @includeIf(theme_view('filter.number'), [
            'inline' => true,
            'filter' => (array) data_get($column, 'filters'),
            '__partial' => $__partial,
        ])
    @elseif ($filterClass->contains('FilterDateTimePicker'))
        @includeIf(theme_view('filter.date_picker'), [
            'inline' => true,
            'filter' => (array) data_get($column, 'filters'),
            'type' => 'datetime',
            'tableName' => $tableName,
            'classAttr' => 'w-full',
            '__partial' => $__partial,
        ])
    @elseif ($filterClass->contains('FilterDatePicker'))
        @includeIf(theme_view('filter.date_picker'), [
            'inline' => true,
            'filter' => (array) data_get($column, 'filters'),
            'type' => 'date',
            'tableName' => $tableName,
            'classAttr' => 'w-full',
            '__partial' => $__partial,
        ])
    @elseif ($filterClass->contains('FilterBoolean'))
        @includeIf(theme_view('filter.boolean'), [
            'inline' => true,
            'filter' => (array) data_get($column, 'filters'),
            '__partial' => $__partial,
        ])
    @elseif ($filterClass->contains('FilterDynamic'))
        <x-dynamic-component
            :component="data_get($column, 'filters.component')"
            :attributes="new \Illuminate\View\ComponentAttributeBag(
                array_merge(
                    data_get($column, 'filters.attributes', []),
                    ['__partial' => $__partial]
                ),
            )"
        />
    @endif
</div>
