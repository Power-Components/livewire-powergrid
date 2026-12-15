<?php

namespace PowerComponents\LivewirePowerGrid\Plugins\Export;

use Generator;
use PowerComponents\LivewirePowerGrid\Column;
use PowerComponents\Turbine\Export\ExportEngine;

class Export
{
    public string $fileName;

    /** @var iterable<int, mixed> */
    public iterable $data;

    public string $striped = '';

    /** @var array<string, mixed> */
    public array $columnWidth = [];

    /** @var array<Column> */
    public array $columns;

    private ?ExportEngine $engine = null;

    private function engine(): ExportEngine
    {
        return $this->engine ??= new ExportEngine();
    }

    public function fileName(string $name): Export
    {
        $this->fileName = $name;

        return $this;
    }

    /**
     * @param  array<int, Column>  $columns
     * @param  iterable<int, mixed>  $data
     */
    public function setData(array $columns, iterable $data): Export
    {
        $this->columns = $columns;

        // Keep the source iterable lazy (e.g. a cursor-backed LazyCollection) so
        // large exports are never fully materialized in memory.
        $this->data = $data;

        return $this;
    }

    /**
     * Titles of the columns that make it into the export file, in column order.
     *
     * @param  array<int, Column>  $columns
     * @return list<string>
     */
    public function exportHeaders(array $columns): array
    {
        return $this->engine()->exportHeaders($columns);
    }

    /**
     * Stream one export row (values aligned to exportHeaders()) at a time, so the
     * caller/writer never holds the whole dataset in memory.
     *
     * @param  iterable<int, mixed>  $data
     * @param  array<int, Column>  $columns
     * @return Generator<int, list<mixed>>
     */
    public function streamRows(iterable $data, array $columns, bool $stripTags): Generator
    {
        return $this->engine()->streamRows($data, $columns, $stripTags);
    }

    /**
     * Backward-compatible eager helper (materializes all rows). Prefer
     * exportHeaders() + streamRows() for large datasets.
     *
     * @param  iterable<int, mixed>  $data
     * @param  array<int, Column>  $columns
     * @return array{headers: list<string>, rows: list<list<mixed>>}
     */
    public function prepare(iterable $data, array $columns, bool $stripTags): array
    {
        return [
            'headers' => $this->exportHeaders($columns),
            'rows' => iterator_to_array($this->streamRows($data, $columns, $stripTags), false),
        ];
    }
}
