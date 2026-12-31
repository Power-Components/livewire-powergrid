<?php

namespace PowerComponents\LivewirePowerGrid\DataSource\Support;

use Illuminate\Support\Collection;
use PowerComponents\LivewirePowerGrid\Components\Filters\FilterInputText;

trait InputOperators
{
    /** Only fields with a declared filter are applied. */
    private function isDeclaredFilter(Collection $filters, string|int $field): bool
    {
        return $filters->contains(function ($filter) use ($field) {
            // A dynamic filter names the field that it changes in its attributes, as in "filters.select.category_id".
            $bound = array_map(
                fn ($value) => is_string($value) && str_starts_with($value, 'filters.') ? str($value)->after('filters.')->after('.')->toString() : null,
                array_values((array) data_get($filter, 'attributes'))
            );

            return in_array((string) $field, [data_get($filter, 'field'), data_get($filter, 'column'), ...$bound], true);
        });
    }

    public function validateInputTextOptions(array $filter, string $field): string
    {
        /** @var array|string $selected */
        $selected = data_get($filter, "input_text_options.$field");

        if (is_array($selected)) {
            $selected = collect($selected)->values()[0];
        }

        return in_array(strval(
            $selected
        ), FilterInputText::getInputTextOperators()) ?
            strval($selected) : 'contains';
    }
}
