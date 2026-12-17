<?php

namespace PowerComponents\LivewirePowerGrid\Support\ViewModels;

use Illuminate\Support\{Arr, Collection};

final readonly class SelectFilterViewModel
{
    /**
     * @param  Collection<array-key, mixed>  $collection
     * @param  array<string, mixed>  $params
     */
    public function __construct(
        public string $alpineData,
        public array $params,
        public Collection $collection,
        public string $field,
        public string $optionValue,
        public string $optionLabel,
        public mixed $wireValue,
        public bool $showOptionAll,
        public bool $showInlineOptions,
    ) {}

    public static function make(
        mixed $filter,
        object $component,
        ?string $tableName,
        string $title,
        mixed $initialValues = [],
    ): self {
        $deferred = (bool) data_get($filter, 'deferred');
        $filtersProperty = data_get($filter, 'filtersProperty');
        $filterField = self::text(data_get($filter, 'field'));
        $rawPathField = data_get($filter, 'modelKey');
        $filterPathField = is_string($rawPathField) || is_int($rawPathField) ? $rawPathField : '';
        $filterBag = is_string($filtersProperty) && $filtersProperty !== '' ? (array) ($component->{$filtersProperty} ?? []) : [];
        $filterRecord = $filterBag[$filterPathField] ?? $filterBag[$filterField] ?? [];
        $filterValues = is_array($filterRecord) ? ($filterRecord['value'] ?? []) : [];
        $selectConfig = (array) config('livewire-powergrid.plugins.select', []);
        $selectLibrary = is_string($selectConfig['default'] ?? null) ? $selectConfig['default'] : 'slim';
        $optionValue = self::text(data_get($filter, 'optionValue'));
        $optionLabel = self::text(data_get($filter, 'optionLabel'));

        $source = data_get($filter, 'dataSource') ?? data_get($filter, 'computedDatasource');
        $rawCollection = is_iterable($source) ? collect($source) : collect();

        $first = $rawCollection->first();
        $isGrouped = is_array($first) && array_key_exists('options', $first);

        $collection = $isGrouped
            ? $rawCollection
            : $rawCollection->map(function ($entry) use ($optionValue, $optionLabel) {
                if (is_array($entry)) {
                    $entry = collect($entry);
                }

                return $entry instanceof Collection ? $entry->only([$optionValue, $optionLabel]) : $entry;
            });

        $params = [
            'tableName' => $tableName,
            'label' => $title,
            'dataField' => data_get($filter, 'field'),
            'optionValue' => data_get($filter, 'optionValue'),
            'optionLabel' => data_get($filter, 'optionLabel'),
            'options' => data_get($filter, 'params'),
            'initialValues' => $initialValues !== [] ? $initialValues : (is_array($filterValues) ? $filterValues : []),
            'appliedFilters' => is_array($filterValues) ? $filterValues : [],
            'deferred' => $deferred,
            'framework' => (array) ($selectConfig[$selectLibrary] ?? []),
        ];

        if ((is_array($filter) || $filter instanceof \ArrayAccess) && Arr::has($filter, ['url', 'method'])) {
            $params['asyncData'] = [
                'url' => data_get($filter, 'url'),
                'method' => data_get($filter, 'method'),
                'parameters' => data_get($filter, 'parameters'),
                'headers' => data_get($filter, 'headers'),
            ];
        } elseif (is_object($filter) && isset($filter->url, $filter->method)) {
            $params['asyncData'] = [
                'url' => data_get($filter, 'url'),
                'method' => data_get($filter, 'method'),
                'parameters' => data_get($filter, 'parameters'),
                'headers' => data_get($filter, 'headers'),
            ];
        }

        return new self(
            alpineData: $selectLibrary === 'tom' ? 'pgTomSelect' : 'pgSlimSelect',
            params: $params,
            collection: $collection,
            field: $filterField,
            optionValue: $optionValue,
            optionLabel: $optionLabel,
            wireValue: data_get($filter, 'wire.value'),
            showOptionAll: ! data_get($params, 'options.disableOptionAll', false),
            showInlineOptions: blank(data_get($params, 'asyncData', [])),
        );
    }

    private static function text(mixed $value): string
    {
        return is_scalar($value) || $value instanceof \Stringable ? (string) $value : '';
    }
}
