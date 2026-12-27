<?php

namespace PowerComponents\LivewirePowerGrid\Concerns;

use Exception;
use PowerComponents\Turbine\Concerns\State\ResolvesGridSorting;
use PowerComponents\Turbine\{GridDefinition, Turbine};

trait Sorting
{
    use ResolvesGridSorting;

    public string $sortField = 'id';

    public string $sortDirection = 'asc';

    public bool $multiSort = false;

    /** @var array<string, string> */
    public array $sortArray = [];

    /** Starts with the order of definition(), unless the component has one of its own. */
    private function applyDefinitionSort(): void
    {
        $definition = $this->definition();

        $hasOwnSort = $this->sortField !== 'id'
            || $this->sortDirection !== 'asc'
            || (new \ReflectionProperty($this, 'sortField'))->class !== self::class;

        if ($hasOwnSort || ! $definition instanceof GridDefinition) {
            return;
        }

        $this->sortField = $definition->sortField;
        $this->sortDirection = Turbine::sanitizeSortDirection($definition->sortDirection);
    }

    /**
     * @throws Exception
     */
    public function sortBy(string $field, string $direction = 'asc'): void
    {
        $sortable = collect($this->declaredColumns())->contains(
            fn ($column) => (bool) data_get($column, 'sortable')
                && in_array($field, [data_get($column, 'field'), data_get($column, 'dataField')], true)
        );

        if (! $sortable) {
            return;
        }

        if ($this->groupingActive() && $this->isGroupColumn($field)) {
            $this->groupDirection = $this->groupDirection === 'desc' ? 'asc' : 'desc';
        } elseif ($this->multiSort) {
            $this->sortByArray($field);
        } else {
            $this->sortDirection = $this->sortField === $field ? $this->reverseSort() : Turbine::sanitizeSortDirection($direction);

            $this->sortField = $field;
        }

        $this->persistState('sorting');

        // A cursor holds the values of the old sort columns, so it cannot carry over to a new sort.
        if (data_get($this->setUp, 'footer.cursorPagination') === true) {
            $this->resetPage(data_get($this->setUp, 'footer.pageName', 'page'));
        }

        $this->afterSort();
    }

    public function afterSort(): void
    {
        $this->renderGridPartials(includeThead: true);
    }

    public function reverseSort(): string
    {
        return $this->sortDirection === 'asc' ? 'desc' : 'asc';
    }

    public function sortByArray(string $field): void
    {
        if (array_key_exists($field, $this->sortArray)) {
            $prevDirection = $this->sortArray[$field];

            if ($prevDirection == 'asc') {
                $this->sortArray[$field] = 'desc';
            } elseif ($prevDirection == 'desc') {
                unset($this->sortArray[$field]);
            }

            return;
        }

        $this->sortArray[$field] = 'asc';
    }

    public function getLabelFromColumn(string $field): string
    {
        $filter = collect($this->columns)->filter(
            fn ($column) => data_get($column, 'dataField') == $field
        )->map(fn ($column) => (array) $column)
            ->first();

        /** @var string $title */
        $title = data_get($filter, 'title');

        return $title;
    }

    public function sortLabel(string $field): void
    {
        if ($this->multiSort && array_key_exists($field, $this->sortArray)) {
            echo ($this->sortArray[$field] == 'desc') ? '&#8595;' : '&#8593;';
        } elseif ($this->multiSort) {
            echo '&#8597;';
        } else {
            if ($this->sortField !== $field) {
                echo '&#8597;';
            } elseif ($this->sortDirection == 'desc') {
                echo '&#8593;';
            } else {
                echo '&#8595;';
            }
        }
    }

    public function showSortIcon(string $field): string
    {
        if ($this->groupingActive() && $this->isGroupColumn($field)) {
            return $this->groupDirection === 'desc' ? 'livewire-powergrid::components.icons.chevron-up' : 'livewire-powergrid::components.icons.chevron-down';
        }

        if ($this->multiSort && array_key_exists($field, $this->sortArray)) {
            return ($this->sortArray[$field] == 'desc') ? 'livewire-powergrid::components.icons.chevron-up' : 'livewire-powergrid::components.icons.chevron-down';
        } elseif ($this->multiSort) {
            return 'livewire-powergrid::components.icons.chevron-up-down';
        } else {
            if ($this->sortField !== $field) {
                return 'livewire-powergrid::components.icons.chevron-up-down';
            } elseif ($this->sortDirection == 'desc') {
                return 'livewire-powergrid::components.icons.chevron-up';
            } else {
                return 'livewire-powergrid::components.icons.chevron-down';
            }
        }
    }

    public function sortIconComponent(string $field): string
    {
        $view = $this->showSortIcon($field);

        return match (true) {
            str_ends_with($view, 'chevron-up-down') => 'chevron-up-down',
            str_ends_with($view, 'chevron-up') => 'chevron-up',
            str_ends_with($view, 'chevron-down') => 'chevron-down',
            default => 'chevron-up-down',
        };
    }

    public function updatedSortDirection(): void
    {
        $this->sortDirection = Turbine::sanitizeSortDirection($this->sortDirection);
    }
}
