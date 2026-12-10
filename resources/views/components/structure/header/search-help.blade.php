@props([
    '__partial' => null,
])

@php($searchKeys = ($__partial ?? $this)->searchKeys())

@if ($searchKeys !== [])
    <div
        class="pg-search-help {{ theme('header.search_box.help_wrapper') }}"
        x-data="{
            open: false,
            insert(example) {
                const input = this.$root.closest('.pg-search')?.querySelector('input[type=text]')
                if (! input) return
                input.value = (input.value.trim() + ' ' + example).trim()
                input.dispatchEvent(new Event('input', { bubbles: true }))
                input.focus()
                this.open = false
            },
        }"
        x-on:click.outside="open = false"
        x-on:keydown.escape="open = false"
    >
        <button
            type="button"
            class="{{ theme('header.search_box.help_button') }}"
            x-on:click="open = ! open"
            x-bind:aria-expanded="open"
            aria-label="{{ trans('livewire-powergrid::datatable.power_search.help') }}"
            title="{{ trans('livewire-powergrid::datatable.power_search.help') }}"
        >?</button>

        <div
            x-show="open"
            x-cloak
            class="{{ theme('header.search_box.help_panel') }}"
        >
            <p class="{{ theme('header.search_box.help_hint') }}">
                {{ trans('livewire-powergrid::datatable.power_search.hint') }}
            </p>
            <ul>
                @foreach ($searchKeys as $searchKey)
                    <li
                        class="{{ theme('header.search_box.help_item') }}"
                        wire:key="pg-search-help-{{ $searchKey['key'] }}"
                    >
                        <span class="{{ theme('header.search_box.help_key') }}">{{ $searchKey['key'] }}</span>
                        @foreach ($searchKey['examples'] as $example)
                            <button
                                type="button"
                                class="{{ theme('header.search_box.help_example') }}"
                                x-on:click="insert(@js($example))"
                            >{{ $example }}</button>
                        @endforeach
                    </li>
                @endforeach
            </ul>
        </div>
    </div>
@endif
