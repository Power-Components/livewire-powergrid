@props([
    'rowIndex' => 0,
    'childIndex' => null,
    'parentId' => null,
    '__partial' => null,
])

@use('PowerComponents\LivewirePowerGrid\Support\{CellRenderer, ColumnViewModel}')

@php
    $__partial = $__partial ?? $this;
    $cellRenderer = new CellRenderer($__partial);
@endphp

@includeWhen(isset($__partial->setUp['responsive']), theme_view('toggle-detail-responsive'), [
    'view' => data_get($__partial->setUp, 'detail.viewIcon') ?? null,
])

@php
    $defaultCollapseIcon = theme_view('toggle-detail');
@endphp

@includeWhen(data_get($__partial->setUp, 'detail.showCollapseIcon'),
    data_get(collect($row->__turbine_rules)->last(), 'toggleDetailView') ?? $defaultCollapseIcon,
    [
        'setUp' => $__partial->setUp,
        'view' => data_get($__partial->setUp, 'detail.viewIcon') ?? null,
    ]
)

@includeWhen($__partial->radio && $__partial->radioAttribute, theme_view('table.radio-row'), [
    'attribute' => $row->{$__partial->radioAttribute} ?? null,
])

@includeWhen($__partial->checkbox && $__partial->checkboxAttribute, theme_view('table.checkbox-row'), [
    'attribute' => $row->{$__partial->checkboxAttribute} ?? null,
    '__partial' => $__partial,
])

@foreach ($__partial->columnViewModels as $columnViewModel)
    @php
        $column = $columnViewModel->column;
        $field = $columnViewModel->dataField;
        $alignClasses = $columnViewModel->alignClasses;
        $stickyKey = $__partial->stickyKey($column);
        $stickyStyle = $__partial->stickyStyle($stickyKey);
    @endphp
    <td
        @class([
            $columnViewModel->isAction ? theme('table.layout.td_actions') : theme('table.layout.td'),
            data_get($column, 'bodyClass'),
            $alignClasses,
        ])
        @style([
            'display:none' => data_get($column, 'hidden'),
            data_get($column, 'bodyStyle'),
            $stickyStyle => $stickyStyle !== '',
        ])
        wire:key="row-{{ $rowId }}-{{ $field }}-{{ $childIndex ?? 0 }}"
        data-column="{{ $columnViewModel->isAction ? 'actions' : $field }}"
        {!! $columnViewModel->stickyAttributes !!}
    >
        @if ($columnViewModel->hasCustomContent && $columnViewModel->customView !== null)
            @include($columnViewModel->customView, $columnViewModel->customParams)
        @elseif ($columnViewModel->isAction)
            <div class="pg-actions">
                @if (method_exists($__partial, 'actionsFromView') && ($actionsFromView = $__partial->actionsFromView($row)))
                    <div wire:key="actions-view-{{ data_get($row, $__partial->realPrimaryKey) }}">
                        {!! $actionsFromView !!}
                    </div>
                @endif

                <div wire:replace.self>
                    <div class="{{ theme('table.body.td.actions_wrapper') }} {{ $alignClasses }}">
                        {!! $__partial->renderActions($row) !!}
                    </div>
                </div>
            </div>
        @else
            @php
                $pluginContent = $__partial->renderColumnContent($column, $row);
            @endphp

            @if ($pluginContent !== null)
                {!! $pluginContent !!}
            @else
                {!! $cellRenderer->renderContentCell($columnViewModel, $row, $rowIndex) !!}
            @endif
        @endif
    </td>
@endforeach
