@props([
    'position' => null,
    'rows' => 0,
])

{{-- Stands in for the rows that are not rendered. pgVirtualScroll sets the height one of them takes. --}}
<tr
    wire:key="pg-spacer-{{ $position }}"
    data-pg-spacer="{{ $position }}"
    aria-hidden="true"
>
    <td style="padding: 0; border: 0; height: calc(var(--pg-spacer-row, 41px) * {{ $rows }})"></td>
</tr>
