<?php

namespace PowerComponents\LivewirePowerGrid\Support\ViewModels;

final readonly class SummaryViewModel
{
    /**
     * @param  array<string, mixed>  $includeData
     */
    public function __construct(
        public string $bodyClass,
        public string $dataColumn,
        public string $style,
        public array $includeData,
    ) {}

    public static function forColumn(mixed $column, string $flag): self
    {
        $customSummaries = collect((array) (data_get($column, 'properties.summarize.custom') ?? []))
            ->filter(fn ($meta): bool => (bool) data_get($meta, $flag))
            ->map(fn ($meta, $key) => [
                'label' => data_get($meta, 'label'),
                'value' => data_get($column, "properties.summarize_values.custom.{$key}"),
            ])
            ->values()
            ->all();

        $bodyClass = data_get($column, 'bodyClass');
        $bodyStyle = data_get($column, 'bodyStyle');
        $dataColumn = data_get($column, 'isAction')
            ? 'actions'
            : data_get($column, 'dataField', data_get($column, 'field'));

        $hiddenStyle = data_get($column, 'hidden') === true ? 'display:none;' : '';
        $style = $hiddenStyle.' '.(is_string($bodyStyle) ? $bodyStyle : '');

        return new self(
            bodyClass: is_string($bodyClass) ? $bodyClass : '',
            dataColumn: is_scalar($dataColumn) ? (string) $dataColumn : '',
            style: $style,
            includeData: [
                'sum' => data_get($column, "properties.summarize.sum.{$flag}") ? data_get($column, 'properties.summarize_values.sum') : null,
                'labelSum' => data_get($column, 'properties.summarize.sum.label'),
                'count' => data_get($column, "properties.summarize.count.{$flag}") ? data_get($column, 'properties.summarize_values.count') : null,
                'labelCount' => data_get($column, 'properties.summarize.count.label'),
                'min' => data_get($column, "properties.summarize.min.{$flag}") ? data_get($column, 'properties.summarize_values.min') : null,
                'labelMin' => data_get($column, 'properties.summarize.min.label'),
                'max' => data_get($column, "properties.summarize.max.{$flag}") ? data_get($column, 'properties.summarize_values.max') : null,
                'labelMax' => data_get($column, 'properties.summarize.max.label'),
                'avg' => data_get($column, "properties.summarize.avg.{$flag}") ? data_get($column, 'properties.summarize_values.avg') : null,
                'labelAvg' => data_get($column, 'properties.summarize.avg.label'),
                'custom' => $customSummaries,
            ],
        );
    }
}
