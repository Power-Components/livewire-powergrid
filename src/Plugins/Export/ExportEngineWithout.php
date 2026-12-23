<?php

namespace PowerComponents\LivewirePowerGrid\Plugins\Export;

use Illuminate\Support\LazyCollection;
use PowerComponents\Turbine\Components\SetUp\Exportable;
use PowerComponents\Turbine\Contracts\Context;
use PowerComponents\Turbine\Export\ExportEngine;

/**
 * Exports everything except the given keys. Rows are skipped while streaming, so the number of keys is not
 * bound by the database's parameter limit.
 */
final class ExportEngineWithout extends ExportEngine
{
    /** @var array<int|string, true> */
    private readonly array $keys;

    /** @param  list<int|string>  $keys */
    public function __construct(array $keys, private readonly string $attribute)
    {
        $this->keys = array_fill_keys($keys, true);
    }

    public function prepareDataset(
        Context $context,
        Exportable|array $exportOptions,
        bool $selected = false
    ): LazyCollection {
        return LazyCollection::make(parent::prepareDataset($context, $exportOptions, $selected))
            ->reject(function (mixed $row): bool {
                $key = data_get($row, $this->attribute);

                return (is_int($key) || is_string($key)) && isset($this->keys[$key]);
            });
    }
}
