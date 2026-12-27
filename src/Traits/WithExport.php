<?php

namespace PowerComponents\LivewirePowerGrid\Traits;

use Exception;
use Illuminate\Bus\Batch;
use Illuminate\Database\Eloquent;
use Illuminate\Support;
use Illuminate\Support\{Collection, Str};
use Illuminate\Support\Facades\Bus;
use Livewire\Attributes\Locked;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use PowerComponents\LivewirePowerGrid\Components\Exports\Export;
use PowerComponents\LivewirePowerGrid\{Components\SetUp\Exportable,
    DataSource\DataTransformer,
    DataSource\ProcessDataSource,
    DataSource\Processors\Database\Handlers\FilterHandler,
    DataSource\Processors\Database\Handlers\SearchHandlerContract};
use PowerComponents\LivewirePowerGrid\Jobs\ExportJob;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Throwable;

/**
 * @property ?Batch $exportBatch
 *
 * @codeCoverageIgnore
 */
trait WithExport
{
    public bool $batchExporting = false;

    public bool $batchFinished = false;

    public string $batchId = '';

    public string $batchName = 'PowerGrid batch export';

    public bool $showExporting = true;

    public int $batchProgress = 0;

    #[Locked]
    public array $exportedFiles = [];

    #[Locked]
    public string $exportableJobClass = ExportJob::class;

    public bool $batchErrors = false;

    // Trait hook: Livewire runs it on every client update, even when the component declares its own updatingSetUp().
    public function updatingWithExport(string $property): void
    {
        if ($property === 'setUp'
            || $property === 'setUp.exportable'
            || str_starts_with($property, 'setUp.exportable.')) {
            throw new CannotUpdateLockedPropertyException($property);
        }
    }

    public function getExportBatchProperty(): ?Batch
    {
        if (empty($this->batchId)) {
            return null;
        }

        return Bus::findBatch($this->batchId);
    }

    public function updateExportProgress(): void
    {
        if (is_null($this->exportBatch)) {
            return;
        }

        $this->batchFinished = $this->exportBatch->finished();
        $this->batchProgress = $this->exportBatch->progress();
        $this->batchErrors = $this->exportBatch->hasFailures();

        if ($this->batchFinished) {
            $this->batchExporting = false;
        }

        $this->onBatchExecuting($this->exportBatch);
    }

    public function downloadExport(string $file): BinaryFileResponse
    {
        abort_unless(
            $file !== ''
            && basename($file) === $file
            && in_array($file, $this->exportedFiles, true),
            403
        );

        $realPath = realpath(storage_path($file));
        $storageBase = realpath(storage_path());

        abort_if(
            $realPath === false
            || $storageBase === false
            || ! str_starts_with($realPath, $storageBase.DIRECTORY_SEPARATOR),
            403
        );

        return response()->download($realPath);
    }

    /**
     * @throws Throwable
     */
    public function runOnQueue(string $exportFileType, string $exportType): bool
    {
        $this->batchExporting = true;
        $this->batchFinished = false;

        $queues = $this->putQueuesToBus($exportFileType, $exportType);

        $batch = Bus::batch([
            $queues->toArray(),
        ])
            ->name($this->batchName)
            ->onQueue($this->getOnQueue())
            ->onConnection($this->getQueuesConnection())
            ->then(fn (Batch $batch) => $this->onBatchThen($batch))
            ->catch(fn (Batch $batch, Throwable $e) => $this->onBatchCatch($batch, $e))
            ->finally(fn (Batch $batch) => $this->onBatchFinally($batch))
            ->dispatch();

        $this->batchId = $batch->id;

        return true;
    }

    private function putQueuesToBus(string $exportableClass, string $fileExtension): Collection
    {
        $processDataSource = tap(ProcessDataSource::make($this), fn ($datasource) => $datasource->get());

        $this->exportedFiles = [];
        $filters = $processDataSource?->component?->filters ?? [];
        $filtered = $processDataSource?->component?->filtered ?? [];
        $queues = collect([]);
        $queueCount = $this->total() > $this->getQueuesCount() ? $this->getQueuesCount() : 1;

        $perPage = (int) ceil($this->total() / $queueCount);

        $offset = 0;

        for ($i = 1; $i <= $queueCount; $i++) {
            $fileName = Str::kebab(basename(str_replace('\\', '/', strval(data_get($this->setUp, 'exportable.fileName'))))).
                '-'.round(($offset + 1), 2).
                '-'.round(($offset + $perPage), 2).
                '-'.$this->getId().
                '.'.$fileExtension;

            $params = [
                'filtered' => $filtered,
                'exportableClass' => $exportableClass,
                'fileName' => $fileName,
                'offset' => $offset,
                'limit' => $perPage,
                'filters' => Support\Facades\Crypt::encrypt($filters),
                'exportable' => $processDataSource?->component->setUp['exportable'],
                'parameters' => Support\Facades\Crypt::encrypt($processDataSource->component->getPublicPropertiesDefinedInComponent() + ['search' => $this->search]),
            ];

            $queues->push(new $this->exportableJobClass(
                get_called_class(),
                $this->columns(),
                $params,
            ));

            $this->exportedFiles[] = $fileName;

            $offset += $perPage;
        }

        return $queues;
    }

    protected function onBatchExecuting(Batch $batch): void {}

    protected function onBatchThen(Batch $batch): void {}

    protected function onBatchCatch(Batch $batch, Throwable $e): void {}

    protected function onBatchFinally(Batch $batch): void {}

    /**
     * @throws Exception
     */
    public function prepareToExport(bool $selected = false): Eloquent\Collection|Collection
    {
        $processDataSource = tap(ProcessDataSource::make($this), fn ($datasource) => $datasource->get());

        $filtered = $processDataSource->component->filtered;

        if ($selected && filled($processDataSource->component->checkboxValues)) {
            $filtered = $processDataSource->component->checkboxValues;
        }

        if ($processDataSource->datasource instanceof Collection) {
            if ($filtered) {
                $results = $processDataSource->get(isExport: true)['results']
                    ->whereIn($this->primaryKey, $filtered);

                $dataTransformer = new DataTransformer($processDataSource->component);

                return $dataTransformer->transform($results)->collection;
            }

            $dataTransformer = new DataTransformer($processDataSource->component);

            return $dataTransformer->transform($processDataSource->datasource)->collection;
        }

        /** @phpstan-ignore-next-line */
        $currentTable = $processDataSource->component->currentTable;

        $property = function (string $property) use ($processDataSource, $currentTable) {
            $property = $processDataSource->component->{$property};

            return Str::of($property)->contains('.')
                ? $property
                : $currentTable.'.'.$property;
        };

        $queryOptions = data_get($this->setUp, 'exportable.queryOptions', []);

        $results = $processDataSource->datasource
            ->where(function ($query) {
                app()->makeWith(SearchHandlerContract::class, [
                    'component' => $this,
                ])->apply($query);
                (new FilterHandler($this))->apply($query);
            })
            ->when($filtered, function ($query, $filtered) use ($property) {
                return $query->whereIn($property('primaryKey'), $filtered);
            })
            ->when($this->sortField, function ($query) use ($processDataSource, $queryOptions) {
                $sortField = $queryOptions['sortField']
                    ?? $processDataSource->component->resolveSortField($processDataSource->component->sortField);
                $sortDirection = $queryOptions['sortDirection'] ?? $processDataSource->component->sortDirection;

                return $query->orderBy($sortField, $sortDirection);
            })
            ->get();

        $dataTransformer = new DataTransformer($processDataSource->component);

        return $dataTransformer->transform($results)->collection;
    }

    public function exportToXLS(bool $selected = false): BinaryFileResponse|bool
    {
        return $this->export(Exportable::TYPE_XLS, $selected);
    }

    public function exportToCsv(bool $selected = false): BinaryFileResponse|bool
    {
        return $this->export(Exportable::TYPE_CSV, $selected);
    }

    /**
     * @throws Exception | Throwable
     */
    private function export(string $exportType, bool $selected): BinaryFileResponse|bool
    {
        $exportableClass = $this->getExportableClassFromConfig($exportType);

        if ($this->getQueuesCount() > 0 && ! $selected) {
            return $this->runOnQueue($exportableClass, $exportType);
        }

        if (count($this->checkboxValues) === 0 && $selected) {
            return false;
        }

        /** @var Export $exportable */
        $exportable = new $exportableClass();

        $currentHiddenStates = collect($this->columns)
            ->mapWithKeys(fn ($column) => [data_get($column, 'field') => data_get($column, 'hidden')]);

        $columnsWithHiddenState = array_map(function ($column) use ($currentHiddenStates) {
            $column->hidden = $currentHiddenStates[$column->field];

            return $column;
        }, $this->columns());

        /** @var string $fileName */
        $fileName = data_get($this->setUp, 'exportable.fileName');
        $exportable
            ->fileName($fileName)
            ->setData($columnsWithHiddenState, $this->prepareToExport($selected));

        return $exportable->download(
            exportOptions: $this->setUp['exportable']
        );
    }

    private function getExportableClassFromConfig(string $exportType): string
    {
        $defaultExportable = strval(config('livewire-powergrid.exportable.default'));

        return strval(data_get(config('livewire-powergrid.exportable'), $defaultExportable.'.'.$exportType));
    }

    private function getQueuesCount(): int
    {
        return intval(data_get($this->setUp, 'exportable.batchExport.queues', 0));
    }

    private function getQueuesConnection(): string
    {
        return strval(data_get($this->setUp, 'exportable.batchExport.onConnection'));
    }

    private function getOnQueue(): string
    {
        return strval(data_get($this->setUp, 'exportable.batchExport.onQueue'));
    }
}
