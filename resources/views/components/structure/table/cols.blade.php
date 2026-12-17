@props([
    'column' => null,
    'columns' => null,
    'enabledFilters' => null,
    'actions' => null,
    'dataField' => null,
    '__partial' => null,
])
@use('PowerComponents\LivewirePowerGrid\Support\ViewModels\ColHeaderViewModel')
@php
    $__partial = $__partial ?? $this;
    $setUp = $__partial->setUp;
    $tableName = $__partial->tableName;
    $headerColumns = $column !== null
        ? [$column]
        : ($columns ?? $__partial->columns);
@endphp
@foreach ($headerColumns as $column)
@php($col = ColHeaderViewModel::forColumn($column, $__partial, $setUp))
<th wire:key="cols-{{ $col->field }}-{{ $tableName }}"
    x-data
    data-column="{{ $col->dataColumn }}"
    @if ($col->sortOrder) sort_order="{{ $col->sortOrder }}" @endif
    @if ($col->isFixedOnResponsive) fixed @endif
    {!! $col->stickyAttributes !!}
    @if ($col->enableSort) x-multisort-shift-click="{{ $__partial->getId() }}"
    wire:click="sortBy({!! js_literal($col->sortKey) !!})" @endif
    @class([
        ($col->isAction ? (theme('table.layout.th_actions') ?: theme('table.layout.th')) : theme('table.layout.th')) => true,
        $col->headerClass => true,
    ])
    @style([
        'display:none' => $col->hidden,
        'cursor:pointer' => $col->enableSort,
        $col->headerStyle => filled($col->headerStyle),
        'width: max-content !important',
        $col->stickyStyle => $col->stickyStyle !== '',
        'position:relative' => $col->resizable && $col->stickySideIsNull,
    ])
>
    <div @class([theme('cols.div'), $col->alignClasses])>
        <span data-value>{!! $col->title !!}</span>

        @if ($col->enableSort)
            @if ($col->sortIcon === 'chevron-up')
                <x-livewire-powergrid::icons.chevron-up width="16" height="16" />
            @elseif ($col->sortIcon === 'chevron-down')
                <x-livewire-powergrid::icons.chevron-down width="16" height="16" />
            @else
                <x-livewire-powergrid::icons.chevron-up-down width="16" height="16" />
            @endif
        @endif
    </div>

    @if ($col->resizable)
        @include(theme_view('table.resize-handle'), ['column' => $column, '__partial' => $__partial])
    @endif
</th>
@endforeach
