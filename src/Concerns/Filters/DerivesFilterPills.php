<?php

namespace PowerComponents\LivewirePowerGrid\Concerns\Filters;

/**
 * Livewire bridge for filter pills, delegating derivation to FilterState.
 */
trait DerivesFilterPills
{
    public function activeFilterCount(): int
    {
        return $this->filterState()->activeCount($this->enabledFilters);
    }

    /**
     * Register or update a single pill (used by plugins like Flatpickr whose
     * formatted label is computed on the client).
     */
    public function addEnabledFilters(string $field, ?string $label): void
    {
        $this->enabledFilters = $this->filterState()->addEnabledFilter(
            $this->enabledFilters,
            $field,
            $label,
        );
    }

    protected function syncFilterPills(): void
    {
        $this->enabledFilters = $this->filterState()->syncPills(
            $this->showFilterPillValue(),
            $this->enabledFilters,
            fn (string $computed): mixed => $this->{$computed}(),
        );

        $this->syncFilterBuilderPills();
    }
}
