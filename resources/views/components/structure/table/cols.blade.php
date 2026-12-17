@props([
    'column' => null,
    'columns' => null,
    'enabledFilters' => null,
    'actions' => null,
    'dataField' => null,
    '__partial' => null,
])
@use('PowerComponents\LivewirePowerGrid\Support\ColumnViewModel')
@use('PowerComponents\Turbine\Components\SetUp\Responsive')
@php
    $__partial = $__partial ?? $this;
    $setUp = $__partial->setUp;
    $tableName = $__partial->tableName;
    $multiSort = $__partial->multiSort;
    $sortArray = $__partial->sortArray;
    $sortField = $__partial->sortField;
    $sortDirection = $__partial->sortDirection;
    $headerColumns = $column !== null
        ? [$column]
        : ($columns ?? $__partial->columns);
@endphp
@foreach ($headerColumns as $column)
@php
    $field = data_get($column, 'dataField', data_get($column, 'field'));

    $sortKey = data_get($column, 'field') ?: $field;

    $isFixedOnResponsive = isset($setUp['responsive'])
        && Responsive::isColumnFixed($column, (array) data_get($setUp, 'responsive.fixedColumns', []));

    $sortOrder = isset($setUp['responsive'])
        ? Responsive::columnSortOrder($column, (array) data_get($setUp, 'responsive.sortOrder', []))
        : null;

    $alignClasses = ColumnViewModel::alignmentClasses(data_get($column, 'align'));

    $stickyKey = $__partial->stickyKey($column);
    $stickyStyle = $__partial->stickyStyle($stickyKey);
    $resizable = $__partial->canResizeColumn($column);
@endphp
<th wire:key="cols-{{ $field }}-{{ $tableName }}"
    x-data
    data-column="{{ data_get($column, 'isAction') ? 'actions' : $field }}"
    @if ($sortOrder) sort_order="{{ $sortOrder }}" @endif
    @if ($isFixedOnResponsive) fixed @endif
    {!! $__partial->stickyAttributes($stickyKey, $__partial->stickySide($column), header: true) !!}
    @if (data_get($column, 'enableSort')) x-multisort-shift-click="{{ $__partial->getId() }}"
    wire:click="sortBy({!! js_literal($sortKey) !!})" @endif
    @class([
        (data_get($column, 'isAction') ? (theme('table.layout.th_actions') ?: theme('table.layout.th')) : theme('table.layout.th')) => true,
        data_get($column, 'headerClass') => true,
    ])
    @style([
        'display:none' => data_get($column, 'hidden') === true,
        'cursor:pointer' => data_get($column, 'enableSort'),
        data_get($column, 'headerStyle') => filled(data_get($column, 'headerStyle')),
        'width: max-content !important',
        $stickyStyle => $stickyStyle !== '',
        'position:relative' => $resizable && $__partial->stickySide($column) === null,
    ])
>
    <div @class([theme('cols.div'), $alignClasses])>
        <span data-value>{!! data_get($column, 'title') !!}</span>

        @if (data_get($column, 'enableSort'))
            @php $sortIcon = $__partial->sortIconComponent($sortKey); @endphp
            @if ($sortIcon === 'chevron-up')
                <x-livewire-powergrid::icons.chevron-up width="16" height="16" />
            @elseif ($sortIcon === 'chevron-down')
                <x-livewire-powergrid::icons.chevron-down width="16" height="16" />
            @else
                <x-livewire-powergrid::icons.chevron-up-down width="16" height="16" />
            @endif
        @endif
    </div>

    @if ($resizable)
        @include(theme_view('table.resize-handle'), ['column' => $column, '__partial' => $__partial])
    @endif
</th>
@endforeach
