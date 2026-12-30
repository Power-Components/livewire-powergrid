<?php

namespace PowerComponents\LivewirePowerGrid\Plugins\Export;

use Exception;
use Illuminate\Bus\Batch;
use Illuminate\Support;
use Illuminate\Support\{Collection, Str};
use Illuminate\Support\Facades\Bus;
use OpenSpout\Writer\XLSX\Writer;
use PowerComponents\LivewirePowerGrid\Column;
use PowerComponents\LivewirePowerGrid\Plugins\Export\Contracts\ExportInterface;
use PowerComponents\LivewirePowerGrid\Plugins\PluginBase;
use PowerComponents\LivewirePowerGrid\Support\ThemeManager;
use PowerComponents\LivewirePowerGrid\Themes\{DaisyUI, Flux};
use PowerComponents\Turbine\Components\SetUp\Exportable;
use PowerComponents\Turbine\DataSource\ProcessDataSource;
use PowerComponents\Turbine\Export\ExportEngine;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Throwable;

/**
 * Feature plugin that renders the export UI into the header zone and handles
 * synchronous (XLS/CSV download) and batched/queued exports.
 *
 * Runtime batch state lives in a single component property: $component->exportState.
 *
 * @codeCoverageIgnore
 */
class ExportPlugin extends PluginBase
{
    public function name(): string
    {
        return 'export';
    }

    public function isEnabled(): bool
    {
        return ! empty(data_get($this->component->setUp, 'exportable'));
    }

    public function scripts(): array
    {
        $theme = ThemeManager::current();
        $js = dirname(__DIR__, 3).'/resources/js/components';
        $files = [];

        if (! $theme || $theme->usesAlpineDropdown()) {
            $files[] = $js.'/pg-dropdown.js';
        }

        if (! $theme || $theme->usesAlpineExport()) {
            $files[] = $js.'/pg-export.js';
        }

        return $files;
    }

    public function handlesZone(string $zone): bool
    {
        return in_array($zone, ['header', 'header.bottom'], true) && $this->isEnabled();
    }

    public function renderZone(string $zone): ?string
    {
        if (! $this->handlesZone($zone)) {
            return null;
        }

        return match ($zone) {
            'header' => $this->renderDropdown(),
            'header.bottom' => $this->renderProgress(),
            default => null,
        };
    }

    /**
     * The export dropdown injected into the header actions row.
     */
    private function renderDropdown(): string
    {
        $exportable = data_get($this->component->setUp, 'exportable');

        /** @var view-string $viewName */
        $viewName = $this->resolveThemeView();

        return view($viewName, [
            'element' => $this->component->headerElement('export'),
            'tableName' => $this->component->tableName,
            'types' => $this->availableTypes((array) data_get($exportable, 'type', [])),
            'total' => $this->component->total(),
            'enabledFiltersCount' => count($this->component->enabledFilters),
            'checkbox' => $this->component->checkbox,
        ])->render();
    }

    /**
     * XLSX needs openspout/openspout (only suggested) unless a custom exporter handles it;
     * CSV always works through the native writer.
     *
     * @param  array<array-key, mixed>  $types
     * @return array<array-key, mixed>
     */
    private function availableTypes(array $types): array
    {
        if (class_exists(Writer::class) || $this->getCustomExportableClass(Exportable::TYPE_XLS)) {
            return $types;
        }

        return array_values(array_filter($types, fn (mixed $type): bool => $type !== Exportable::TYPE_XLS));
    }

    /**
     * The batch-export progress/download panel rendered below the header.
     * Turbine ships no default panel: the user opts in by registering their
     * own view via Exportable::progressView(). The view receives $exportState
     * (keys: exporting, finished, id, progress, files, errors) and $tableName.
     */
    private function renderProgress(): ?string
    {
        $exportable = data_get($this->component->setUp, 'exportable');

        /** @var view-string|null $progressView */
        $progressView = data_get($exportable, 'progressView');

        if (! is_string($progressView) || blank($progressView)) {
            return null;
        }

        return view($progressView, [
            'exportState' => $this->component->exportState,
            'tableName' => $this->component->tableName,
        ])->render();
    }

    /**
     * Pick the theme-specific export view so each theme keeps its native look
     * (DaisyUI popover, Flux dropdown, Tailwind/Alpine dropdown). Custom themes
     * fall back to the Tailwind-styled default view.
     *
     * @return view-string
     */
    private function resolveThemeView(): string
    {
        $tokenView = theme_view('header.export');

        if ($tokenView !== '' && view()->exists($tokenView)) {
            /** @var view-string&non-empty-string $tokenView */
            return $tokenView;
        }

        $theme = ThemeManager::current();

        $variant = match (true) {
            $theme instanceof DaisyUI => 'daisyui',
            $theme instanceof Flux => 'flux',
            default => 'index',
        };

        /** @var view-string $view */
        $view = "powergrid-plugins::Export.themes.{$variant}";

        return $view;
    }

    public function exportToXLS(bool $selected = false): BinaryFileResponse|bool
    {
        return $this->export(Exportable::TYPE_XLS, $selected);
    }

    public function exportToCsv(bool $selected = false): BinaryFileResponse|bool
    {
        return $this->export(Exportable::TYPE_CSV, $selected);
    }

    public function downloadExport(string $file): ?BinaryFileResponse
    {
        /** @var array<int, string> $exportedFiles */
        $exportedFiles = (array) data_get($this->component->exportState, 'files', []);

        if ($file === '' || basename($file) !== $file || ! in_array($file, $exportedFiles, true)) {
            return null;
        }

        /** @var string $disk */
        $disk = data_get($this->component->setUp, 'exportable.disk', 'local');

        /** @var string $directory */
        $directory = data_get($this->component->setUp, 'exportable.directory', '');

        $directory = trim($directory, '/');
        $path = $directory !== '' ? $directory.'/'.$file : $file;

        $storage = Support\Facades\Storage::disk($disk);

        $realPath = realpath($storage->path($path));
        $base = realpath($storage->path($directory));

        if ($realPath === false || $base === false
            || ! str_starts_with($realPath, rtrim($base, DIRECTORY_SEPARATOR).DIRECTORY_SEPARATOR)) {
            return null;
        }

        return response()
            ->download($realPath)
            ->deleteFileAfterSend(boolval(data_get($this->component->setUp, 'exportable.deleteFileAfterSend', true)));
    }

    public function exportBatch(): ?Batch
    {
        /** @var string|null $id */
        $id = data_get($this->component->exportState, 'id');
        $id = strval($id);

        if (empty($id)) {
            return null;
        }

        return Bus::findBatch($id);
    }

    public function updateExportProgress(): void
    {
        $batch = $this->exportBatch();

        if (is_null($batch)) {
            return;
        }

        $finished = $batch->finished();

        $this->component->exportState = array_merge($this->component->exportState, [
            'finished' => $finished,
            'progress' => $batch->progress(),
            'errors' => $batch->hasFailures(),
            'exporting' => ! $finished,
        ]);

        $this->component->onPluginUpdated('export', 'batchExecuting', ['batch' => $batch]);
    }

    /**
     * @throws Exception | Throwable
     */
    private function export(string $exportType, bool $selected): BinaryFileResponse|bool
    {
        $this->component->scrubClientFilters();

        if ($this->getQueuesCount() > 0 && ! $selected) {
            if ((bool) data_get($this->component->exportState, 'exporting')) {
                return false;
            }

            $exportableClass = $this->getExportableClassFromConfig($exportType);

            return $this->runOnQueue($exportableClass, $exportType);
        }

        $allSelected = $selected && $this->component->allRecordsSelected();

        $selectedKeys = $selected && ! $allSelected ? $this->component->selectedKeys() : [];

        if ($selected && ! $allSelected && $selectedKeys === []) {
            return false;
        }

        /** @var string $fileName */
        $fileName = data_get($this->component->setUp, 'exportable.fileName');

        /** @var array<string, mixed> $exportOptions */
        $exportOptions = (array) data_get($this->component->setUp, 'exportable', []);

        if ($selected && ! $allSelected) {
            $exportOptions['selectedKeys'] = $selectedKeys;
        }

        // "Select all" covers every record the filters match, except the ones a checkbox rule blocks.
        $blockedKeys = $allSelected ? $this->component->blockedSelectionKeys() : [];
        $exportEngine = $blockedKeys === []
            ? new ExportEngine()
            : new ExportEngineWithout($blockedKeys, $this->component->checkboxAttribute);

        if ($customExportableClass = $this->getCustomExportableClass($exportType)) {
            /** @var Export&ExportInterface $exporter */
            $exporter = new $customExportableClass();

            /** @var array<int, Column> $columns */
            $columns = $exportEngine->prepareColumns($this->component);

            $exporter->fileName($fileName)->setData(
                $columns,
                $exportEngine->prepareDataset($this->component, $exportOptions, $selected)
            );

            return $exporter->download($exportOptions);
        }

        $filePath = $exportEngine->build(
            context: $this->component,
            exportType: $exportType,
            fileName: $fileName,
            exportOptions: $exportOptions,
            selected: $selected
        );

        $deleteFileAfterSend = boolval(data_get($exportOptions, 'deleteFileAfterSend', true));

        $downloadName = (string) preg_replace('/-[0-9a-f]{8}(-[0-9a-f]{4}){3}-[0-9a-f]{12}(?=\.\w+$)/i', '', basename($filePath));

        return response()
            ->download($filePath, $downloadName)
            ->deleteFileAfterSend($deleteFileAfterSend);
    }

    /**
     * @throws Throwable
     */
    private function runOnQueue(string $exportFileType, string $exportType): bool
    {
        $this->component->exportState = array_merge($this->component->exportState, [
            'exporting' => true,
            'finished' => false,
        ]);

        $queues = $this->putQueuesToBus($exportFileType, $exportType);
        $componentClass = $this->component::class;

        $batch = Bus::batch($queues->toArray())
            ->name($this->getBatchName())
            ->onQueue($this->getOnQueue())
            ->onConnection($this->getQueuesConnection())
            // Callbacks get a fresh component: serializing this one would carry client-set state into the worker.
            ->then(fn (Batch $batch) => (new $componentClass())->onPluginUpdated('export', 'batchThen', ['batch' => $batch]))
            ->catch(fn (Batch $batch, Throwable $e) => (new $componentClass())->onPluginUpdated('export', 'batchCatch', ['batch' => $batch, 'exception' => $e]))
            ->finally(fn (Batch $batch) => (new $componentClass())->onPluginUpdated('export', 'batchFinally', ['batch' => $batch]))
            ->dispatch();

        $this->component->exportState = array_merge($this->component->exportState, [
            'id' => $batch->id,
        ]);

        return true;
    }

    /** @return Collection<int, mixed> */
    private function putQueuesToBus(string $exportableClass, string $fileExtension): Collection
    {
        $component = $this->component;
        $processDataSource = tap(ProcessDataSource::make($component), fn ($datasource) => $datasource->get());

        $files = [];
        $filters = $component->filters;
        $filtered = $component->filtered;
        $queues = collect([]);

        $total = (int) $component->total();
        $queueCount = $total > $this->getQueuesCount() ? $this->getQueuesCount() : 1;

        $perPage = (int) ceil($total / $queueCount);

        $offset = 0;

        /** @var class-string $jobClass */
        $jobClass = $this->getJobClass();

        /** @var string $exportFileName */
        $exportFileName = data_get($component->setUp, 'exportable.fileName');

        for ($i = 1; $i <= $queueCount; $i++) {
            $fileName = Str::kebab($exportFileName).
                '-'.round(($offset + 1), 2).
                '-'.round(($offset + $perPage), 2).
                '-'.$component->getId().
                '.'.$fileExtension;

            $params = [
                'filtered' => $filtered,
                'exportableClass' => $exportableClass,
                'fileName' => $fileName,
                'offset' => $offset,
                'limit' => $perPage,
                'filters' => Support\Facades\Crypt::encrypt($filters),
                'exportable' => (array) $component->setUp['exportable'],
                'parameters' => Support\Facades\Crypt::encrypt($component->getPublicPropertiesDefinedInComponent() + [
                    'search' => $component->search,
                    'sortField' => $component->sortField,
                    'sortDirection' => $component->sortDirection,
                    'sortArray' => $component->sortArray,
                    'softDeletes' => $component->softDeletes,
                    'activeTab' => $component->activeTab,
                    'filterBuilder' => $component->filterBuilder,
                ]),
                'authGuard' => auth()->getDefaultDriver(),
                'authId' => auth()->id(),
            ];

            $queues->push(new $jobClass(
                get_class($component),
                $component->columns,
                $params,
            ));

            $files[] = $fileName;

            $offset += $perPage;
        }

        $this->component->exportState = array_merge($this->component->exportState, [
            'files' => $files,
        ]);

        return $queues;
    }

    /**
     * The exporter mapped in config when it is not a built-in OpenSpout one; built-in
     * exports run through the Turbine ExportEngine.
     */
    private function getCustomExportableClass(string $exportType): ?string
    {
        $exportableClass = data_get(config('livewire-powergrid.exportable'), config()->string('livewire-powergrid.exportable.default').'.'.$exportType);

        if (! is_string($exportableClass)
            || ! class_exists($exportableClass)
            || str_starts_with($exportableClass, 'PowerComponents\\LivewirePowerGrid\\Plugins\\Export\\OpenSpout\\')) {
            return null;
        }

        return $exportableClass;
    }

    private function getExportableClassFromConfig(string $exportType): string
    {
        /** @var string $defaultExportable */
        $defaultExportable = config('livewire-powergrid.exportable.default');

        /** @var string|null $exportableClass */
        $exportableClass = data_get(config('livewire-powergrid.exportable'), $defaultExportable.'.'.$exportType);

        if (empty($exportableClass) || ! class_exists($exportableClass)) {
            throw new Exception(
                "PowerGrid export driver not found for [{$defaultExportable}.{$exportType}]. ".
                "Check 'livewire-powergrid.exportable.default' and make sure the '{$defaultExportable}' driver maps '{$exportType}' to an existing class (and that openspout/openspout is installed)."
            );
        }

        return strval($exportableClass);
    }

    private function getQueuesCount(): int
    {
        /** @var int|string|null $queues */
        $queues = data_get($this->component->setUp, 'exportable.batchExport.queues', 0);

        return intval($queues);
    }

    private function getQueuesConnection(): string
    {
        /** @var string|null $connection */
        $connection = data_get($this->component->setUp, 'exportable.batchExport.onConnection');

        return strval($connection);
    }

    private function getOnQueue(): string
    {
        /** @var string|null $onQueue */
        $onQueue = data_get($this->component->setUp, 'exportable.batchExport.onQueue');

        return strval($onQueue);
    }

    private function getBatchName(): string
    {
        /** @var string $name */
        $name = data_get($this->component->setUp, 'exportable.batchName', 'PowerGrid batch export');

        return $name;
    }

    private function getJobClass(): string
    {
        /** @var string|null $jobClass */
        $jobClass = data_get($this->component->setUp, 'exportable.jobClass');

        return ! empty($jobClass) ? $jobClass : ExportJob::class;
    }
}
