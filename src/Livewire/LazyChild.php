<?php

namespace PowerComponents\LivewirePowerGrid\Livewire;

use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\Mechanisms\ComponentRegistry;
use PowerComponents\LivewirePowerGrid\Column;
use stdClass;

/** @codeCoverageIgnore */
class LazyChild extends Component
{
    #[Locked]
    public bool $checkbox = false;

    #[Locked]
    public bool $checkboxAll = false;

    #[Locked]
    public string $checkboxAttribute = '';

    #[Locked]
    public bool $radio = false;

    #[Locked]
    public string $radioAttribute = '';

    #[Locked]
    public Collection $data;

    #[Locked]
    public array $theme;

    #[Locked]
    public array $setUp;

    #[Locked]
    public Collection $columns;

    #[Locked]
    public string $tableName;

    #[Locked]
    public string $primaryKey = '';

    #[Locked]
    public string|int $realPrimaryKey = '';

    #[Locked]
    public string $parentName;

    #[Locked]
    public string|int $childIndex;

    #[Locked]
    public ?string $parentId = null;

    public function actionsFromView(mixed $row): ?View
    {
        $parentComponent = $this->getComponentAlias();

        if (method_exists($parentComponent, 'actionsFromView')) {
            return app($parentComponent)->actionsFromView($row);
        }

        return null;
    }

    public function shouldShowEditOnClick(array|Column|stdClass $column, mixed $row): bool
    {
        $parentComponent = $this->getComponentAlias();

        return app($parentComponent)->shouldShowEditOnClick($column, $row);
    }

    public function shouldShowToggleable(array|Column|stdClass $column, mixed $row): bool
    {
        $parentComponent = $this->getComponentAlias();

        return app($parentComponent)->shouldShowToggleable($column, $row);
    }

    private function getComponentAlias(): ?string
    {
        if (class_exists(ComponentRegistry::class)) {

            return app(ComponentRegistry::class)->getClass($this->parentName);
        }

        return app('livewire.finder')->resolveClassComponentClassName($this->parentName);
    }

    public function render(): View
    {
        return view('livewire-powergrid::livewire.lazy-child');
    }
}
