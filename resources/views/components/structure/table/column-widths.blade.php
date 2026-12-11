@props([
    '__partial' => null,
])
@php
    $__partial = $__partial ?? $this;
@endphp
{{-- Column widths of resizableColumns(): pgColumnResize rewrites these rules while a column is dragged. --}}
<style
    data-pg-table="table_base_{{ $__partial->tableName }}"
    data-pg-widths="{{ json_encode((object) $__partial->columnWidthsByKey()) }}"
    data-pg-min="{{ $__partial::MIN_COLUMN_WIDTH }}"
    data-pg-max="{{ $__partial::MAX_COLUMN_WIDTH }}"
>{!! $__partial->columnWidthsCss() !!}</style>
<div
    data-pg-resize-line
    x-cloak
    style="display: none"
    class="{{ theme('cols.resize_line') }}"
></div>
