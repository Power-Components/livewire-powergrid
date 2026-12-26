@if ($recordCount)
    <p
        role="status"
        class="{{ theme('pagination.records_text', 'leading-5 text-center text-zinc-700 text-md dark:text-zinc-300 sm:text-right') }}"
    >
        <span class="font-semibold total">{{ number_format($paginator->total()) }}</span>
        {{ trans('livewire-powergrid::datatable.pagination.results') }}
    </p>
@endif
