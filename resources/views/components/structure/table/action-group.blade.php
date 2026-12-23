@props([
    'label' => '',
    'iconHtml' => '',
    'items' => [],
])

<div
    x-data="pgActionGroup"
    x-on:keydown.escape="close(true)"
    x-on:focusout="leave($event)"
    class="{{ theme('table.action_group.wrapper') }}"
>
    <button
        type="button"
        x-ref="trigger"
        x-on:click.stop="toggle($event)"
        x-on:keydown.down.prevent="show('first')"
        x-on:keydown.up.prevent="show('last')"
        aria-haspopup="menu"
        x-bind:aria-expanded="open"
        @if ($label === '') aria-label="{{ __('livewire-powergrid::datatable.labels.action') }}" @endif
        class="{{ theme('table.action_group.trigger') }}"
    >
        {!! $iconHtml !!}
        @if ($label !== '')
            <span>{{ $label }}</span>
        @endif
    </button>

    <div
        x-show="open"
        x-cloak
        x-ref="panel"
        role="menu"
        x-bind:style="position"
        x-on:click.outside="close()"
        x-on:click="close(true)"
        x-on:keydown="move($event)"
        class="{{ theme('table.action_group.panel') }}"
    >
        @foreach ($items as $item)
            <div
                role="none"
                class="{{ theme('table.action_group.item') }}"
            >{!! $item !!}</div>
        @endforeach
    </div>
</div>
