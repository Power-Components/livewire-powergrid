<?php

namespace PowerComponents\LivewirePowerGrid\Support\ViewModels;

use Illuminate\View\ComponentAttributeBag;

final readonly class InputTextFilterViewModel
{
    /**
     * @param  array<array-key, string>  $inputTextOptions
     */
    public function __construct(
        public string $field,
        public string $title,
        public array $inputTextOptions,
        public bool $showSelectOptions,
        public string $placeholder,
        public ?string $customComponent,
        public ComponentAttributeBag $customAttributes,
        public string $headerStyle,
        public mixed $wireOperator,
        public mixed $wireValue,
        public bool $isDisabled,
    ) {}

    /**
     * @param  array<string, mixed>  $enabledFilters
     */
    public static function make(mixed $filter, mixed $column, array $enabledFilters): self
    {
        $fieldClassName = data_get($filter, 'className');
        $field = self::text(data_get($filter, 'field'));
        $title = self::text(data_get($column, 'title'));
        $operators = (array) data_get($filter, 'operators', []);
        $placeholder = self::text(data_get($filter, 'placeholder'));
        $componentAttributes = (array) data_get($filter, 'attributes', []);

        $defaultOperators = is_string($fieldClassName) && method_exists($fieldClassName, 'getInputTextOperators')
            ? (array) $fieldClassName::getInputTextOperators()
            : [];

        $inputTextOptions = array_map(
            fn (mixed $option): string => self::text($option),
            count($operators) > 0 ? $operators : $defaultOperators,
        );
        $showSelectOptions = ! (count($inputTextOptions) === 1 && in_array('contains', $inputTextOptions, true));

        $defaultPlaceholder = data_get($column, 'placeholder') ?: data_get($column, 'title');
        $overridePlaceholder = $placeholder ?: $defaultPlaceholder;
        $resolvedPlaceholder = self::text($componentAttributes['placeholder'] ?? $overridePlaceholder);

        $filterArray = is_array($filter) ? $filter : [];
        unset($filterArray['placeholder']);

        $params = array_merge(
            [
                'showSelectOptions' => $showSelectOptions,
                'placeholder' => $resolvedPlaceholder,
                ...$componentAttributes,
            ],
            $filterArray,
        );

        $customComponent = $params['component'] ?? null;
        unset($params['operators'], $params['attributes']);

        $headerStyle = data_get($column, 'headerStyle');
        $isDisabled = isset($enabledFilters[$field])
            && is_array($enabledFilters[$field])
            && boolval($enabledFilters[$field]['disabled'] ?? false) === true;

        return new self(
            field: $field,
            title: $title,
            inputTextOptions: $inputTextOptions,
            showSelectOptions: $showSelectOptions,
            placeholder: $resolvedPlaceholder,
            customComponent: is_string($customComponent) && $customComponent !== '' ? $customComponent : null,
            customAttributes: new ComponentAttributeBag($params),
            headerStyle: is_string($headerStyle) ? $headerStyle : '',
            wireOperator: data_get($filter, 'wire.operator'),
            wireValue: data_get($filter, 'wire.value'),
            isDisabled: $isDisabled,
        );
    }

    private static function text(mixed $value): string
    {
        return is_scalar($value) || $value instanceof \Stringable ? (string) $value : '';
    }
}
