<?php

namespace PowerComponents\LivewirePowerGrid\Support;

use Illuminate\Contracts\Support\{Htmlable, Renderable};
use Illuminate\Support\{Arr, Str};
use PowerComponents\LivewirePowerGrid\PowerGridComponent;

final readonly class CellRenderer
{
    public function __construct(private PowerGridComponent $component) {}

    public function render(object $row, int $rowIndex, ?int $childIndex, string|int $rowId): string
    {
        $html = '';
        $actionsWrapperClass = theme('table.body.td.actions_wrapper');
        $hasActionsFromView = method_exists($this->component, 'actionsFromView');

        foreach ($this->component->columnViewModels as $column) {
            $html .= $this->renderCell($column, $row, $rowIndex, $childIndex, $rowId, $actionsWrapperClass, $hasActionsFromView);
        }

        return $html;
    }

    /**
     * The `<td>` of the given columns (every column when null), keyed by their `data-column`.
     *
     * @param  list<string>|null  $dataFields
     * @return array<string, string>
     */
    public function renderColumns(?array $dataFields, object $row, string|int $rowId): array
    {
        $cells = [];
        $actionsWrapperClass = theme('table.body.td.actions_wrapper');
        $hasActionsFromView = method_exists($this->component, 'actionsFromView');

        foreach ($this->component->columnViewModels as $column) {
            $key = $column->isAction ? 'actions' : $column->dataField;

            if ($dataFields === null || (! $column->isAction && in_array($column->dataField, $dataFields, true))) {
                $cells[$key] = $this->renderCell($column, $row, 1, null, $rowId, $actionsWrapperClass, $hasActionsFromView);
            }
        }

        return $cells;
    }

    private function renderCell(
        ColumnViewModel $column,
        object $row,
        int $rowIndex,
        ?int $childIndex,
        string|int $rowId,
        string $actionsWrapperClass,
        bool $hasActionsFromView,
    ): string {
        return '<td class="'.$column->tdClass.'"'.($column->tdStyle !== '' ? ' style="'.$column->tdStyle.'"' : '')
            .' wire:key="row-'.e((string) $rowId).'-'.e($column->dataField).'-'.e((string) ($childIndex ?? 0)).'"'
            .' data-column="'.e($column->isAction ? 'actions' : $column->dataField).'"'.$column->stickyAttributes.'>'
            .$this->renderCellBody(
                $column,
                $row,
                $rowIndex,
                trim($actionsWrapperClass.' '.$column->alignClasses),
                $hasActionsFromView,
            )
            .'</td>';
    }

    private function renderCellBody(
        ColumnViewModel $column,
        object $row,
        int $rowIndex,
        string $actionsWrapperClass,
        bool $hasActionsFromView,
    ): string {
        if ($column->hasCustomContent && $column->customView !== null) {
            /** @var view-string $view */
            $view = $column->customView;

            return view($view, $column->customParams)->render();
        }

        if ($column->isAction) {
            return $this->renderActionCell($row, $actionsWrapperClass, $hasActionsFromView);
        }

        $pluginContent = $this->component->renderColumnContent($column->column, $row);

        if ($pluginContent !== null) {
            return $pluginContent;
        }

        return $this->renderContentCell($column, $row, $rowIndex);
    }

    private function renderActionCell(object $row, string $actionsWrapperClass, bool $hasActionsFromView): string
    {
        $html = '<div class="pg-actions">';

        if ($hasActionsFromView) {
            $rendered = $this->toHtmlString($this->component->actionsFromView($row));

            if ($rendered !== '') {
                $pk = data_get($row, $this->component->realPrimaryKey);
                $html .= '<div wire:key="actions-view-'.e(is_scalar($pk) ? (string) $pk : '').'">'.$rendered.'</div>';
            }
        }

        return $html.'<div wire:replace.self><div class="'.$actionsWrapperClass.'">'
            .$this->component->renderActions($row).'</div></div></div>';
    }

    public function renderContentCell(ColumnViewModel $column, object $row, int $rowIndex): string
    {
        $rawContent = $row->{$column->field} ?? '';

        $renderedTemplate = is_array($rawContent) ? $this->component->renderRowTemplate($rawContent) : null;

        if ($renderedTemplate !== null || is_array($rawContent)) {
            $rawContent = '';
        }

        if ($rawContent instanceof \UnitEnum) {
            $rawContent = $rawContent instanceof \BackedEnum ? $rawContent->value : $rawContent->name;
        }

        $truncate = data_get($column->column, 'pluginData.truncate');
        $tooltipFull = null;

        if ($rawContent instanceof Htmlable) {
            $content = $rawContent->toHtml();
        } elseif ($column->rawHtml && is_string($rawContent)) {
            $content = $rawContent;
        } elseif (is_scalar($rawContent) || $rawContent instanceof \Stringable) {
            $stringValue = (string) $rawContent;

            if (is_array($truncate) && filled($stringValue) && ! $column->index) {
                $limit = $truncate['limit'] ?? null;
                $end = $truncate['end'] ?? '...';

                if (is_int($limit)) {
                    $truncated = Str::limit($stringValue, $limit, is_string($end) ? $end : '...');

                    if ($truncated !== $stringValue) {
                        $tooltipFull = $stringValue;
                        $stringValue = $truncated;
                    }
                }
            }

            $content = e($stringValue);
        } else {
            $content = '';
        }

        $fieldClass = $column->contentClassField !== '' ? ($row->{$column->contentClassField} ?? '') : '';

        $spanClass = $column->spanClassStatic ?? e(Arr::toCssClasses([
            is_scalar($fieldClass) || $fieldClass instanceof \Stringable ? (string) $fieldClass : '',
            $this->contentClassFor($column, $content),
        ]));

        $tooltipView = ($tooltipFull !== null && (bool) data_get($truncate, 'tooltip'))
            ? theme_view('table.column-tooltip')
            : '';

        /** @var view-string $tooltipView */
        $position = data_get($truncate, 'position', 'top');
        $position = is_string($position) ? $position : 'top';

        $plain = $renderedTemplate === null && $tooltipView === '';

        // A plain cell without content classes needs no wrappers: about a third of a row's markup.
        if ($plain && trim($spanClass) === '') {
            return (string) ($column->index ? $rowIndex : $content);
        }

        $inner = match (true) {
            $renderedTemplate !== null => $renderedTemplate,
            $tooltipView !== '' => $this->renderTooltip(
                $tooltipView,
                $content,
                (string) $tooltipFull,
                $position,
            ),
            default => '<div>'.($column->index ? $rowIndex : $content).'</div>',
        };

        return '<span class="'.$spanClass.'">'.$inner.'</span>';
    }

    /** @param  view-string  $view */
    private function renderTooltip(string $view, string $display, string $full, string $position): string
    {
        return view($view, [
            'display' => $display,
            'full' => $full,
            'position' => $position,
        ])->render();
    }

    private function toHtmlString(mixed $value): string
    {
        return match (true) {
            is_string($value) => $value,
            $value instanceof Renderable => $value->render(),
            $value instanceof \Stringable => (string) $value,
            default => '',
        };
    }

    private function contentClassFor(ColumnViewModel $column, string $content): string
    {
        if (is_string($column->contentClasses)) {
            return $column->contentClasses;
        }

        if (! array_key_exists($content, $column->contentClasses)) {
            return '';
        }

        $class = $column->contentClasses[$content];

        return is_scalar($class) ? (string) $class : '';
    }
}
