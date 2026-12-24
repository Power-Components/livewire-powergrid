@if($paginator->count() > 0)
    @if (method_exists($paginator, 'getCursorName'))
        {{-- Cursor pagination: previous/next only, no counts. --}}
        @if ($paginator->hasPages())
            <div class="flex items-center justify-end gap-2 ml-auto">
                <flux:button
                    size="sm"
                    icon="chevron-left"
                    :disabled="$paginator->previousCursor() === null"
                    wire:click="setPage('{{ $paginator->previousCursor()?->encode() }}', '{{ $paginator->getCursorName() }}')"
                    aria-label="{{ __('Previous') }}"
                />
                <flux:button
                    size="sm"
                    icon="chevron-right"
                    :disabled="$paginator->nextCursor() === null"
                    wire:click="setPage('{{ $paginator->nextCursor()?->encode() }}', '{{ $paginator->getCursorName() }}')"
                    aria-label="{{ __('Next') }}"
                />
            </div>
        @endif
    @elseif ($paginator->hasPages())
        <flux:pagination :paginator="$paginator" class="w-full justify-between! md:justify-end! gap-2! border-t-0! pt-0!" scroll-to />
    @elseif (! method_exists($paginator, 'getCursorName'))
        @if($recordCount === 'full')
            <p class="{{ theme('pagination.count_text') }} ml-auto">
                {{ trans('livewire-powergrid::datatable.pagination.showing') }}
                <span class="{{ theme('pagination.count_value') }} firstItem">{{ $paginator->firstItem() }}</span>
                {{ trans('livewire-powergrid::datatable.pagination.to') }}
                <span class="{{ theme('pagination.count_value') }} lastItem">{{ $paginator->lastItem() }}</span>
                {{ trans('livewire-powergrid::datatable.pagination.of') }}
                <span class="{{ theme('pagination.count_value') }} total">{{ $paginator->total() }}</span>
                {{ trans('livewire-powergrid::datatable.pagination.results') }}
            </p>
        @elseif($recordCount === 'short')
            <p class="{{ theme('pagination.count_text') }} ml-auto">
                <span class="{{ theme('pagination.count_value') }} firstItem">{{ $paginator->firstItem() }}</span>
                –
                <span class="{{ theme('pagination.count_value') }} lastItem">{{ $paginator->lastItem() }}</span>
                /
                <span class="{{ theme('pagination.count_value') }} total">{{ $paginator->total() }}</span>
            </p>
        @elseif($recordCount === 'min')
            <p class="{{ theme('pagination.count_text') }} ml-auto">
                <span class="{{ theme('pagination.count_value') }} firstItem">{{ $paginator->firstItem() }}</span>
                –
                <span class="{{ theme('pagination.count_value') }} lastItem">{{ $paginator->lastItem() }}</span>
            </p>
        @endif
    @endif
@endif
