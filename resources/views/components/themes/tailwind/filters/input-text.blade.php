@props([
    'enabledFilters' => [],
    'column' => null,
    'inline' => null,
    'filter' => null,
])
<div>
    @php
        $vm = \PowerComponents\LivewirePowerGrid\Support\ViewModels\InputTextFilterViewModel::make(
            $filter,
            $column,
            (array) $enabledFilters,
        );
    @endphp

    @if ($vm->customComponent)
        <x-dynamic-component
            :component="$vm->customComponent"
            :attributes="$vm->customAttributes"
        />
    @else
        <div
            @class([theme('filter.input_text.base'), 'space-y-1' => !$inline])
        >
            @if (!$inline)
                <label class="{{ theme('filter.label') }}">
                    {{ $vm->title }}
                </label>
            @endif
            <div @class([
                'w-full space-y-2 sm:flex sm:space-y-0' => !$inline && $vm->showSelectOptions,
                'flex flex-col space-y-1.5 gap-1' => $inline && $vm->showSelectOptions,
            ])>
                @if ($vm->showSelectOptions)
                    <div @class([
                        'pl-0 w-full sm:pr-3 sm:w-1/2' => !$inline,
                    ])>
                        <div class="relative">
                            <select
                                class="{{ theme('filter.input_text.select') }}"
                                style="{{ $vm->headerStyle }}"
                                data-cy="input_text_options_{{ $tableName }}_{{ $vm->field }}"
                                {{ $vm->wireOperator }}
                            >
                                @foreach ($vm->inputTextOptions as $key => $value)
                                    <option
                                        wire:key="input-text-options-{{ $tableName }}-{{ $key . '-' . $value }}"
                                        value="{{ $value }}"
                                    >{{ trans('livewire-powergrid::datatable.input_text_options.' . $value) }}</option>
                                @endforeach
                            </select>
                        </div>
                    </div>
                @endif
                <div @class([
                    'pl-0 w-full sm:w-1/2' => !$inline && $vm->showSelectOptions,
                ])>
                    <input
                        data-cy="input_text_{{ $tableName }}_{{ $vm->field }}"
                        wire:key="input-{{ $vm->field }}"
                        data-id="{{ $vm->field }}"
                        @if ($vm->isDisabled) disabled
                            @else
                                {{ $vm->wireValue }} @endif
                        type="text"
                        class="{{ theme('filter.input_text.input') }}"
                        placeholder="{{ $vm->placeholder }}"
                    />
                </div>
            </div>
        </div>
    @endif
</div>
