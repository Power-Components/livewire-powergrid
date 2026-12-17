@props([
    'inline' => true,
    'filter' => null,
    'tableName' => null,
    'multiple' => true,
    'initialValues' => [],
    'options' => [],
    'title' => '',
    'theme' => null,
    '__partial' => null,
])

@php
    $vm = \PowerComponents\LivewirePowerGrid\Support\ViewModels\SelectFilterViewModel::make(
        $filter,
        $__partial ?? $this,
        $tableName,
        $title,
        $initialValues,
    );
@endphp

<div
    x-cloak
    wire:ignore
    x-data="{{ $vm->alpineData }}"
    data-pg-params="{{ json_encode($vm->params) }}"
>
    @if (filled($filter))
        <div class="{{ theme('filter.select.base') }}">
            @if (!$inline)
                <label class="{{ theme('filter.label', 'block text-sm font-semibold text-zinc-700 dark:text-zinc-300') }}">
                    {{ $title }}
                </label>
            @endif

            <select
                @if ($multiple) multiple @endif
                class="{{ theme('filter.multi_select.select') }}"
                {{ $vm->wireValue }}
                x-ref="select_picker_{{ $vm->field }}_{{ $tableName }}"
            >
                @if ($vm->showOptionAll)
                    <option value="">{{ trans('livewire-powergrid::datatable.multi_select.all') }}</option>
                @endif

                @if ($vm->showInlineOptions)
                    @foreach ($vm->collection->toArray() as $item)
                        @if (isset($item['options']) && isset($item['label']))
                            <optgroup label="{{ $item['label'] }}">
                                @foreach ($item['options'] as $subItem)
                                    <option
                                        wire:key="multi-select-option-{{ $loop->parent->index }}-{{ $loop->index }}"
                                        value="{{ $subItem[$vm->optionValue] ?? '' }}"
                                    >
                                        {{ $subItem[$vm->optionLabel] ?? '' }}
                                    </option>
                                @endforeach
                            </optgroup>
                        @else
                            <option
                                wire:key="multi-select-option-{{ $loop->index }}"
                                value="{{ $item[$vm->optionValue] ?? '' }}"
                            >
                                {{ $item[$vm->optionLabel] ?? '' }}
                            </option>
                        @endif
                    @endforeach
                @endif
            </select>
        </div>
    @endif
</div>
