<?php

namespace PowerComponents\LivewirePowerGrid\Concerns;

/**
 * Column::sticky(): pins columns while the table scrolls horizontally.
 * Left cells share a slot index with their header cell; the browser measures the
 * header widths and sets `--pg-sticky-{slot}` on the table (see pgSticky).
 */
trait StickyColumns
{
    public const string STICKY_CHECKBOX = '__checkbox';

    /**
     * Left offset slot per cell key, in header order: the checkbox first, then each sticky column.
     *
     * @return array<string, int>
     */
    public function stickySlots(): array
    {
        $keys = collect($this->columns)
            ->filter(fn ($column) => $this->stickySide($column) === 'left')
            ->map(fn ($column) => $this->stickyKey($column))
            ->values()
            ->all();

        if ($keys !== [] && $this->checkbox) {
            array_unshift($keys, self::STICKY_CHECKBOX);
        }

        return array_flip($keys);
    }

    public function stickyKey(mixed $column): string
    {
        $key = data_get($column, 'dataField') ?: data_get($column, 'field');

        return is_scalar($key) ? (string) $key : '';
    }

    /** The checkbox cell follows the left sticky columns. */
    public function stickyCheckboxSide(): ?string
    {
        return isset($this->stickySlots()[self::STICKY_CHECKBOX]) ? 'left' : null;
    }

    /** 'left', 'right' or null, as set by Column::sticky(). */
    public function stickySide(mixed $column): ?string
    {
        $side = data_get($column, 'sticky');

        return $side === 'left' || $side === 'right' ? $side : null;
    }

    /** Inline offset of a left sticky cell, '' for any other cell. */
    public function stickyStyle(string $key): string
    {
        $slot = $this->stickySlots()[$key] ?? null;

        return $slot === null ? '' : "left: var(--pg-sticky-{$slot}, 0px)";
    }

    /** Attributes of a sticky cell: its side, plus the slot on header cells so the browser can measure them. */
    public function stickyAttributes(string $key, ?string $side, bool $header = false): string
    {
        if ($side === null) {
            return '';
        }

        $slot = $this->stickySlots()[$key] ?? null;

        return ' data-pg-sticky="'.$side.'"'.($header && $slot !== null ? ' data-pg-sticky-slot="'.$slot.'"' : '');
    }
}
