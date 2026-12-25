@props([
    'tableName' => null,
    '__partial' => null,
    'loading' => false,
])

@use('PowerComponents\LivewirePowerGrid\Support\RowRenderer')

@php
    $__partial = $__partial ?? $this;
    $tableName = $tableName ?? $__partial->tableName;
    $rowRenderer = RowRenderer::canRenderDirect() ? new RowRenderer($__partial) : null;
    $responsive = isset($__partial->setUp['responsive']);
    $hasDetail = isset($__partial->setUp['detail']);
    $grouping = $__partial->groupingActive();
    $previousGroup = null;
    $groupRuns = [];
    $window = $loading ? null : $__partial->virtualWindow();
@endphp
<tbody
    wire:partial="pg-tbody-{{ $tableName }}"
    wire:key="tbody-{{ $tableName }}"
    class="pg-tbody {{ theme('table.layout.tbody') }}"
    @if ($grouping) x-data="{ collapsed: {} }" @endif
    @if ($window) data-pg-offset="{{ $window['offset'] }}" data-pg-total="{{ $window['total'] }}" data-pg-query="{{ $window['query'] }}" data-pg-max="{{ $window['max'] }}" @endif
>
    @if ($loading)
        @include(theme_view('table.header'), ['loading' => true, '__partial' => $__partial])
    @else
        @includeWhen($__partial->hasColumnFilters && ! $__partial->filterBuilderHidesDefaultFilters(), theme_view('table.inline-filters'), [
            '__partial' => $__partial,
            'tableName' => $tableName,
        ])

        @if (count($__partial->records) === 0)
            @include(theme_view('table.th-empty'), [
                '__partial' => $__partial,
            ])
        @else
            @includeWhen($__partial->headerTotalColumn, theme_view('table.summarize'), [
                '__partial' => $__partial,
                'isHeader' => true,
            ])

            @includeWhen($__partial->checkbox, theme_view('table.select-all-banner'), ['__partial' => $__partial])

            @includeWhen($window !== null, theme_view('table.virtual-spacer'), ['position' => 'above', 'rows' => $window['offset'] ?? 0])

            {{-- Plain PHP conditions inside this loop: around each @if Livewire adds two comments, and it walks every
                 previous sibling of each wire:* element, so comments between rows make big pages quadratic. --}}
            @foreach ($__partial->records as $row)
                @php
                    $groupAttributes = [];
                    if ($grouping) {
                        $groupLabel = $__partial->groupLabel($row);
                        // Case-insensitive databases sort "Fruit" and "fruit" as the same value, mixed together.
                        $group = mb_strtolower($groupLabel);
                        $startsGroup = $group !== $previousGroup;
                        $previousGroup = $group;
                        // A label can come back later (accents, custom groupLabel()): each run needs its own key.
                        $groupRuns[$group] = ($groupRuns[$group] ?? 0) + (int) $startsGroup;
                        $groupKey = md5($group . ($groupRuns[$group] > 1 ? '-' . $groupRuns[$group] : ''));
                        $groupAttributes = ['x-show' => "!collapsed['{$groupKey}']"];
                    }
                @endphp

                <?php if ($grouping && $startsGroup): ?>
                    @include(theme_view('table.group-header'), [
                        '__partial' => $__partial,
                        'label' => $groupLabel,
                        'groupKey' => $groupKey,
                    ])
                <?php endif; ?>

                @php
                    $rowId = data_get($row, $__partial->realPrimaryKey);
                    $rowIndex = ($window['offset'] ?? 0) + $loop->iteration;
                    $class = theme('table.layout.tr');
                    if ($loop->odd) {
                        $class .= ' ' . theme('table.layout.tr_striped');
                    } else {
                        $class .= ' ' . theme('table.layout.tr_not_striped');
                    }
                    $rowUrl = $__partial->rowUrl($row);
                    // The browser refuses to open other schemes (javascript:, data:): such a row is not a link.
                    $rowUrlScheme = $rowUrl !== null ? strtolower((string) parse_url(trim($rowUrl), PHP_URL_SCHEME)) : '';
                    $rowClass = $class;
                    $linkAttributes = [];
                    if ($rowUrl !== null && in_array($rowUrlScheme, ['', 'http', 'https'], true)) {
                        $rowClass .= ' ' . theme('table.layout.tr_clickable');
                        $linkAttributes = ['x-pg-row-link' => true, 'data-pg-row-url' => $rowUrl, 'tabindex' => '0'];
                    }
                @endphp

                <tr {{ $__partial->rowAttributes($row, new \Illuminate\View\ComponentAttributeBag([
                    'wire:key' => 'row-' . $rowId,
                    'data-pg-row-id' => $rowId,
                    'class' => $rowClass,
                    ...$groupAttributes,
                    ...$linkAttributes,
                    ...($window ? ['aria-rowindex' => $rowIndex + 1] : []),
                ])) }}>
                    <?php if ($rowRenderer): ?>
                        {!! $rowRenderer->render($row, $rowIndex, null, null, $rowId) !!}
                    <?php else: ?>
                        @include(theme_view('table.row'), [
                            'rowIndex' => $rowIndex,
                            '__partial' => $__partial,
                        ])
                    <?php endif; ?>
                </tr>

                <?php if ($hasDetail && $__partial->isDetailOpen($rowId)): ?>
                    @php
                        $detail = $__partial->detailForRow($row);
                    @endphp
                    <?php if (filled($detail['view'])): ?>
                        <tr
                            wire:key="powergrid-detail-{{ $rowId }}"
                            class="{{ $class }}"
                            @if ($grouping) x-show="!collapsed['{{ $groupKey }}']" @endif
                        >
                            <td colspan="999">
                                @include($detail['view'], [
                                    'id' => $rowId,
                                    'options' => $detail['options'] ?? [],
                                    'row' => $row,
                                ])
                            </td>
                        </tr>
                    <?php endif; ?>
                <?php endif; ?>

                <?php if ($responsive): ?>
                    <?php if ($rowRenderer): ?>
                        {!! $rowRenderer->renderExpandRow($rowId) !!}
                    <?php else: ?>
                        @include(theme_view('table.responsive-container'), ['__partial' => $__partial])
                    <?php endif; ?>
                <?php endif; ?>
            @endforeach

            @includeWhen($window !== null, theme_view('table.virtual-spacer'), [
                'position' => 'below',
                'rows' => ($window['total'] ?? 0) - ($window['offset'] ?? 0) - count($__partial->records),
            ])

            @includeWhen($__partial->footerTotalColumn, theme_view('table.summarize'), [
                '__partial' => $__partial,
                'isHeader' => false,
            ])
        @endif
    @endif
</tbody>
