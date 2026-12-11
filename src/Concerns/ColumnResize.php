<?php

namespace PowerComponents\LivewirePowerGrid\Concerns;

use Livewire\Attributes\Locked;

/**
 * resizableColumns(): drag the edge of a header cell to set the column width.
 * Widths are kept per field and rendered as one CSS rule per column (see pgColumnResize),
 * so cells re-rendered by partials keep their width without JS.
 */
trait ColumnResize
{
    public const int MIN_COLUMN_WIDTH = 48;

    public const int MAX_COLUMN_WIDTH = 2000;

    /** @var array<string, int> field => width in px */
    #[Locked]
    public array $columnWidths = [];

    protected bool $resizableColumns = false;

    /** Call from setUp(). */
    protected function resizableColumns(bool $enabled = true): static
    {
        $this->resizableColumns = $enabled;

        return $this;
    }

    public function hasResizableColumns(): bool
    {
        return $this->resizableColumns;
    }

    public function canResizeColumn(mixed $column): bool
    {
        $field = data_get($column, 'field');

        return $this->resizableColumns
            && is_string($field)
            && $field !== ''
            && ! data_get($column, 'isAction');
    }

    /** Sets a column width in px, or back to its natural width with null. */
    public function resizeColumn(string $field, int|float|null $width = null): void
    {
        $this->skipGridRender();

        $column = collect($this->columns)->first(fn ($column) => data_get($column, 'field') === $field);

        if ($column === null || ! $this->canResizeColumn($column)) {
            return;
        }

        if ($width === null) {
            unset($this->columnWidths[$field]);
        } else {
            $this->columnWidths[$field] = $this->clampColumnWidth($width);
        }

        $this->persistState('columns');
    }

    /** @param  array<array-key, mixed>  $widths  field => width, as stored by the persist driver */
    protected function restoreColumnWidths(array $widths): void
    {
        $this->columnWidths = [];

        foreach ($this->columns as $column) {
            $field = data_get($column, 'field');
            $width = is_string($field) ? ($widths[$field] ?? null) : null;

            if (is_numeric($width) && $this->canResizeColumn($column)) {
                $this->columnWidths[(string) $field] = $this->clampColumnWidth((float) $width);
            }
        }
    }

    /**
     * Widths keyed by the cells' `data-column`, for the browser.
     *
     * @return array<string, int>
     */
    public function columnWidthsByKey(): array
    {
        $widths = [];

        foreach ($this->columns as $column) {
            $field = data_get($column, 'field');

            if (is_string($field) && isset($this->columnWidths[$field]) && $this->canResizeColumn($column)) {
                $widths[$this->stickyKey($column)] = $this->columnWidths[$field];
            }
        }

        return $widths;
    }

    /** The rules pgColumnResize writes too: keep both in step. */
    public function columnWidthsCss(): string
    {
        $table = 'table[id='.self::cssString('table_base_'.$this->tableName).']';
        $css = "{$table}>thead>tr>th [data-value]{min-width:0;overflow:hidden;text-overflow:ellipsis}";

        foreach ($this->columnWidthsByKey() as $key => $width) {
            $cell = '[data-column='.self::cssString($key).']';
            $css .= "{$table}>thead>tr>{$cell},{$table}>tbody>tr>{$cell}"
                ."{box-sizing:border-box;width:{$width}px;min-width:{$width}px;max-width:{$width}px;overflow:hidden;text-overflow:ellipsis}"
                ."{$table}>tbody>tr>{$cell} div{overflow:hidden;text-overflow:ellipsis}";
        }

        return $css;
    }

    private function clampColumnWidth(int|float $width): int
    {
        return (int) max(self::MIN_COLUMN_WIDTH, min(self::MAX_COLUMN_WIDTH, round($width)));
    }

    /** A quoted CSS string that cannot close the <style> element. */
    private static function cssString(string $value): string
    {
        return '"'.str_replace(['\\', '"', '<', "\n"], ['\\\\', '\\"', '\\3c ', '\\a '], $value).'"';
    }
}
