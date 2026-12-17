<?php

namespace PowerComponents\LivewirePowerGrid\Support\ViewModels;

use PowerComponents\LivewirePowerGrid\PowerGridComponent;
use PowerComponents\LivewirePowerGrid\Support\ColumnViewModel;
use PowerComponents\Turbine\Components\SetUp\Responsive;

final readonly class ColHeaderViewModel
{
    public function __construct(
        public string $field,
        public string $sortKey,
        public string $dataColumn,
        public bool $isAction,
        public bool $isFixedOnResponsive,
        public ?int $sortOrder,
        public string $alignClasses,
        public string $stickyAttributes,
        public string $stickyStyle,
        public bool $stickySideIsNull,
        public bool $resizable,
        public bool $enableSort,
        public bool $hidden,
        public string $headerClass,
        public string $headerStyle,
        public string $title,
        public string $sortIcon,
    ) {}

    /**
     * @param  array<string, mixed>  $setUp
     */
    public static function forColumn(mixed $column, PowerGridComponent $component, array $setUp): self
    {
        $field = self::text(data_get($column, 'dataField', data_get($column, 'field')));
        $rawField = self::text(data_get($column, 'field'));
        $sortKey = $rawField !== '' ? $rawField : $field;
        $isAction = (bool) data_get($column, 'isAction');
        $hasResponsive = isset($setUp['responsive']);

        $fixedColumns = array_values(array_filter(
            (array) data_get($setUp, 'responsive.fixedColumns', []),
            'is_string',
        ));
        $isFixedOnResponsive = $hasResponsive && Responsive::isColumnFixed($column, $fixedColumns);

        $rawSortOrder = (array) data_get($setUp, 'responsive.sortOrder', []);
        $sortOrderMap = [];

        foreach ($rawSortOrder as $key => $order) {
            if (is_string($key) && is_numeric($order)) {
                $sortOrderMap[$key] = (int) $order;
            }
        }

        $sortOrder = $hasResponsive ? Responsive::columnSortOrder($column, $sortOrderMap) : null;

        $stickyKey = $component->stickyKey($column);
        $stickySide = $component->stickySide($column);
        $enableSort = (bool) data_get($column, 'enableSort');
        $headerClass = data_get($column, 'headerClass');
        $headerStyle = data_get($column, 'headerStyle');
        $title = data_get($column, 'title');

        return new self(
            field: $field,
            sortKey: $sortKey,
            dataColumn: $isAction ? 'actions' : $field,
            isAction: $isAction,
            isFixedOnResponsive: $isFixedOnResponsive,
            sortOrder: $sortOrder,
            alignClasses: ColumnViewModel::alignmentClasses(data_get($column, 'align')),
            stickyAttributes: $component->stickyAttributes($stickyKey, $stickySide, header: true),
            stickyStyle: $component->stickyStyle($stickyKey),
            stickySideIsNull: $stickySide === null,
            resizable: $component->canResizeColumn($column),
            enableSort: $enableSort,
            hidden: data_get($column, 'hidden') === true,
            headerClass: is_string($headerClass) ? $headerClass : '',
            headerStyle: is_string($headerStyle) ? $headerStyle : '',
            title: is_scalar($title) ? (string) $title : '',
            sortIcon: $enableSort ? $component->sortIconComponent($sortKey) : '',
        );
    }

    private static function text(mixed $value): string
    {
        return is_scalar($value) || $value instanceof \Stringable ? (string) $value : '';
    }
}
