<?php

namespace PowerComponents\LivewirePowerGrid\Concerns;

use Exception;
use Livewire\Attributes\On;

/** @codeCoverageIgnore */
trait Listeners
{
    #[On('pg:editable-{tableName}')]
    public function inputTextChanged(string|int $id, string $field, string $value): void
    {
        // Only fields declared with editable() are accepted.
        if (str_contains($field, '.') || ! in_array($field, $this->editableFields(), true)) {
            return;
        }

        data_set($this, "$field.{$id}", $value);

        $this->onUpdatedEditable($id, $field, $value);

        $this->dispatch('pg:editable-close-'.$id);
    }

    #[On('pg:toggleable-{tableName}')]
    public function toggleableChanged(string $id, string $field, string $value): void
    {
        $this->onUpdatedToggleable($id, $field, $value);
    }

    /**
     * @throws Exception
     */
    #[On('pg:toggleColumn-{tableName}')]
    public function toggleColumn(string $field): void
    {
        foreach ($this->columns as &$column) {
            if (data_get($column, 'field') === $field) {
                data_set($column, 'hidden', ! data_get($column, 'hidden'));

                break;
            }
        }

        $this->persistState('columns');
    }

    #[On('pg:eventRefresh-{tableName}')]
    public function refresh(): void
    {
        if (($this->total() > 0) && ($this->totalCurrentPage - 1) === 0) {
            $this->previousPage();

            return;
        }

        if ($this->hasLazyEnabled) {
            $this->additionalCacheKey = uniqid();
        }

        $this->dispatch('$commit')->self();
    }

    /**
     * dataFields of the columns declared with editable(), the only fields inputTextChanged() may write.
     *
     * @return array<int, string>
     */
    private function editableFields(): array
    {
        return collect($this->columns())
            ->filter(fn ($column) => filled(data_get($column, 'editable')))
            ->map(fn ($column) => strval(data_get($column, 'dataField', data_get($column, 'field'))))
            ->filter()
            ->values()
            ->all();
    }
}
