{{-- blade-formatter-disable --}}
@props([
    '__partial' => null,
    'isHeader' => true,
])

@php
    $__partial = $__partial ?? $this;
    $flag = $isHeader ? 'header' : 'footer';
@endphp

<tr
    wire:key="summarize-{{ $isHeader ? 'header' : 'footer' }}-{{ $__partial->tableName }}"
    class="{{ theme('table.layout.tr') }}"
>
    @if(data_get($__partial->setUp, 'detail.showCollapseIcon'))
        <td class="{{ theme('table.layout.td') }}"></td>
    @endif
    @if($__partial->checkbox)
        <td class="{{ theme('table.layout.td') }}"></td>
    @endif
    @foreach ($__partial->visibleColumns as $column)
        @php($summary = \PowerComponents\LivewirePowerGrid\Support\ViewModels\SummaryViewModel::forColumn($column, $flag))
        <td class="{{ theme('table.layout.td') . ' ' . $summary->bodyClass }}"
            data-column="{{ $summary->dataColumn }}"
            style="{{ $summary->style }}">
            @include(theme_view('summarize'), $summary->includeData)
        </td>
    @endforeach
    @if(isset($actions) && count($actions))
        <th class="{{ theme('table.layout.th') . ' ' . data_get($column, 'headerClass') }}" scope="col"
           colspan="{{count($actions)}}">
        </th>
    @endif
</tr>
{{-- blade-formatter-enable --}}
