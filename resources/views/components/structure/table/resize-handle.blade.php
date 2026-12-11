@props([
    'column' => null,
    '__partial' => null,
])
@php
    $__partial = $__partial ?? $this;
    $field = (string) data_get($column, 'field');
    $width = $__partial->columnWidths[$field] ?? null;
    $label = trans('livewire-powergrid::datatable.labels.resize_column').': '.trim(strip_tags((string) data_get($column, 'title')));
@endphp
{{-- Arrows resize, Shift+arrows in bigger steps, Enter or double click restores the natural width. --}}
<span
    role="separator"
    aria-orientation="vertical"
    tabindex="0"
    aria-label="{{ $label }}"
    title="{{ $label }}"
    aria-valuemin="{{ $__partial::MIN_COLUMN_WIDTH }}"
    aria-valuemax="{{ $__partial::MAX_COLUMN_WIDTH }}"
    @if ($width) aria-valuenow="{{ $width }}" @endif
    data-pg-resize-handle
    data-field="{{ $field }}"
    data-cy="resize-handle-{{ $field }}"
    x-on:pointerdown="resizeStart($event)"
    x-on:click.stop.prevent
    x-on:dblclick.stop.prevent="resizeTo($el, null)"
    x-on:keydown="resizeKey($event)"
    class="{{ theme('cols.resize_handle') }}"
></span>
