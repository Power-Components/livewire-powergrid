@props([
    '__partial' => null,
    'label' => '',
    'groupKey' => '',
])

@php
    $__partial = $__partial ?? $this;
    $groupColumn = collect($__partial->columns)->first(fn ($column) => data_get($column, 'field') === $__partial->groupBy);
    $groupTitle = (string) data_get($groupColumn, 'title', '');
@endphp

<tr
    wire:key="pg-group-{{ $__partial->tableName }}-{{ $groupKey }}"
    data-pg-group
    class="{{ theme('table.group.tr') }}"
>
    <td
        colspan="999"
        class="{{ theme('table.group.td') }}"
    >
        <button
            type="button"
            x-on:click="collapsed['{{ $groupKey }}'] = !collapsed['{{ $groupKey }}']"
            x-bind:aria-expanded="!collapsed['{{ $groupKey }}']"
            class="{{ theme('table.group.button') }}"
        >
            <span
                x-bind:class="collapsed['{{ $groupKey }}'] && '-rotate-90'"
                class="{{ theme('table.group.icon') }}"
            >{!! \PowerComponents\LivewirePowerGrid\Support\IconRenderer::render('livewire-powergrid::icons.chevron-down', ['class' => 'h-4 w-4']) !!}</span>
            @if ($groupTitle !== '')
                <span class="{{ theme('table.group.title') }}">{{ strip_tags($groupTitle) }}:</span>
            @endif
            <span class="{{ theme('table.group.label') }}">{{ $label }}</span>
        </button>
    </td>
</tr>
