@php
    use PowerComponents\Turbine\DataSource\DataTransformer;
    use PowerComponents\LivewirePowerGrid\PowerGridComponent;

    $dataTransformer = new DataTransformer($this);

    /** @var PowerGridComponent $this */
@endphp

<div
    class="pg-container {{ theme('layout.container') }}"
    @if ($deferLoading) wire:init="fetchDatasource" @endif
>
    {!! $this->renderPluginAssets() !!}

    {!! $this->renderPluginZone('top') !!}

    <div
        id="power-grid-table-container-{{ $tableName }}"
        class="pg-table-wrapper {{ theme('layout.card', theme('layout.wrapper')) }}"
    >
        @include(theme_view('header'), [
            'enabledFilters' => $enabledFilters,
            '__partial' => $this,
        ])

        @if ($this->usesFilterFlyout() && ! $this->filterBuilderHidesDefaultFilters())
            @php
                $filtersFromColumns = collect($columns)
                    ->filter(fn($column) => filled(data_get($column, 'filters')));
            @endphp

            @include(theme_view($this->filterPanelView()), [
                '__partial' => $this,
                'tableName' => $tableName,
                'filtersFromColumns' => $filtersFromColumns,
            ])
        @endif

        <div>
            <div
                @class([
                    'pg-table-responsive',
                    'overflow-auto' => $readyToLoad,
                    'overflow-hidden' => !$readyToLoad,
                    'pg-virtual-scroll' => isset($this->setUp['virtualScroll']),
                    theme('table.layout.container'),
                ])
                @isset($this->setUp['responsive']) x-data="pgResponsive" @endisset
                @isset($this->setUp['virtualScroll'])
                    x-data="pgVirtualScroll"
                    tabindex="0"
                    style="max-height: {{ data_get($this->setUp, 'virtualScroll.height') }}"
                @endisset
            >
                <div @if ($this->hasResizableColumns()) x-data="pgColumnResize" data-pg-resize class="relative" @endif>
                    @if ($this->hasResizableColumns())
                        @include(theme_view('table.column-widths'), ['__partial' => $this])
                    @endif

                    <table
                        id="table_base_{{ $tableName }}"
                        class="pg-table {{ theme('table.layout.table') }} {{ theme('table.layout.sticky') }}"
                        @if ($this->stickySlots() !== []) x-data="pgSticky" @endif
                    >
                        @include(theme_view('table.thead'), [
                            'loading' => false,
                            '__partial' => $this,
                        ])

                        @if ($readyToLoad)
                            @include(theme_view('table.tbody'), ['__partial' => $this])
                        @else
                            @include(theme_view('table.tbody'), ['__partial' => $this, 'loading' => true])
                        @endif
                    </table>
                </div>
            </div>

            @include(theme_view('footer'), ['__partial' => $this])
        </div>
    </div>

    @include(theme_view('table.confirm-dialog'))
</div>
