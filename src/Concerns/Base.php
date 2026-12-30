<?php

namespace PowerComponents\LivewirePowerGrid\Concerns;

use Livewire\Attributes\{Computed, Locked};
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use PowerComponents\LivewirePowerGrid\{Facades\PowerGrid, PowerGridFields};

trait Base
{
    public string $primaryKey = 'id';

    public ?string $primaryKeyAlias = null;

    public bool $ignoreTablePrefix = true;

    public string $tableName = '';

    public array $setUp = [];

    public bool $showErrorBag = false;

    public bool $rowIndex = true;

    public bool $deferLoading = false;

    public bool $readyToLoad = false;

    public string $loadingComponent = '';

    /** Server-owned: built in mount() from columns(). A browser update to it is rejected. */
    #[Locked]
    public array $columns = [];

    /**
     * setUp is built on the server. The browser may change single display options, such as the rows per page.
     */
    public function updatingSetUp(mixed $value, ?string $key = null): void
    {
        $key = (string) $key;

        // A whole section (no dot in the key) and the options below belong to the server.
        $blocked = ! str_contains($key, '.')
            || $key === 'header.softDeletes'
            || str_contains($key, 'includeViewOn')
            || str_ends_with($key, '.view')
            || str_ends_with($key, '.viewIcon');

        if ($blocked) {
            throw new CannotUpdateLockedPropertyException('setUp.'.$key);
        }
    }

    public array $headers = [];

    public string $search = '';

    public string $currentTable = '';

    public int $totalCurrentPage = 0;

    public bool $supportModel = true;

    public bool $paginateRaw = false;

    public bool $measurePerformance = false;

    public bool $isExporting = false;

    public function fields(): PowerGridFields
    {
        return PowerGrid::fields();
    }

    #[Computed]
    public function realPrimaryKey(): string
    {
        return $this->primaryKeyAlias ?? $this->primaryKey;
    }

    public function customThemeClass(): ?string
    {
        return null;
    }

    public function relationSearch(): array
    {
        return [];
    }

    public function searchMorphs(): array
    {
        return [];
    }

    public function header(): array
    {
        return [];
    }

    public function setUp(): array
    {
        return [];
    }

    public function columns(): array
    {
        return [];
    }

    public function filters(): array
    {
        return [];
    }

    public function summarizeFormat(): array
    {
        return [];
    }

    public function rowTemplates(): array
    {
        return [];
    }
}
