<?php

namespace PowerComponents\LivewirePowerGrid\Plugins\Editable;

use Livewire\Attributes\On;
use PowerComponents\LivewirePowerGrid\Column;
use PowerComponents\LivewirePowerGrid\Plugins\PluginBase;
use PowerComponents\Turbine\Column as TurbineColumn;
use PowerComponents\Turbine\Components\Rules\{RuleEditOnClick, RuleManager};
use stdClass;

/**
 * @deprecated Use Column::editable() / InlineEditPlugin instead.
 */
class EditablePlugin extends PluginBase
{
    public static function boot(): void
    {
        /**
         * @deprecated Use Column::editable() / editableAs*() instead.
         */
        Column::macro('editOnClick', function (
            bool $hasPermission = true,
            string $dataField = '',
            ?string $fallback = null,
            bool $saveOnMouseOut = false,
        ): Column {
            /** @var Column $this */
            $this->pluginData['editable'] = [
                'hasPermission' => $hasPermission,
                'fallback' => $fallback,
                'saveOnMouseOut' => $saveOnMouseOut,
            ];

            if (filled($dataField)) {
                $this->dataField = $dataField;
            }

            return $this;
        });

        // Register rule modifiers
        RuleManager::registerModifiers(static::ruleModifiers());

        /**
         * @deprecated Use Column::editable() with when() or Rule::editOnClick() with editable() instead.
         */
        RuleManager::macro('editOnClick', function (string $column): RuleEditOnClick {
            return new RuleEditOnClick($column);
        });
    }

    /** @return list<string> */
    public static function ruleModifiers(): array
    {
        return ['editOnClickVisibility', 'fieldHideEditOnClick'];
    }

    /**
     * @param  array<string, mixed>  $rule
     * @return array{editOnClickVisibility: mixed, fieldHideEditOnClick: bool}
     */
    public function processRuleModifiers(array $rule, bool $apply): array
    {
        return [
            'editOnClickVisibility' => $apply ? data_get($rule, 'rule.editOnClickVisibility') : [],
            'fieldHideEditOnClick' => $apply && (bool) data_get($rule, 'rule.fieldHideEditOnClick'),
        ];
    }

    public function name(): string
    {
        return 'editable';
    }

    public function isEnabled(): bool
    {
        return collect($this->component->declaredColumns())
            ->contains(fn ($column) => ! empty(data_get($column, 'pluginData.editable')));
    }

    /** @param  TurbineColumn|array<string, mixed>|stdClass  $column */
    public function handles(TurbineColumn|array|stdClass $column): bool
    {
        return ! empty(data_get($column, 'pluginData.editable'));
    }

    public function scripts(): array
    {
        return [
            dirname(__DIR__, 3).'/resources/js/stores/edit-on-click.js',
            __DIR__.'/index.js',
        ];
    }

    public function styles(): array
    {
        return [__DIR__.'/index.css'];
    }

    /** @param  TurbineColumn|array<string, mixed>|stdClass  $column */
    public function render(TurbineColumn|array|stdClass $column, mixed $row): ?string
    {
        if ($this->shouldShowEditOnClick($column, $row)) {
            /** @var view-string $viewName */
            $viewName = 'powergrid-plugins::Editable.index';

            return view($viewName, [
                'tableName' => $this->component->tableName,
                'primaryKey' => $this->component->realPrimaryKey,
                'row' => $row,
                'field' => data_get($column, 'dataField', data_get($column, 'field')),
                'currentTable' => $this->component->currentTable,
                'showErrorBag' => config('livewire-powergrid.show_error_bag'),
                'editable' => data_get($column, 'pluginData.editable'),
            ])->render();
        }

        return null;
    }

    #[On('pg:editable-{tableName}')]
    public function inputTextChanged(mixed ...$params): void
    {
        [$field, $id, $value] = array_pad($params, 3, null);
        if (! is_string($field) || ! is_scalar($id) || ! (is_scalar($value) || $value === null) || ! $this->isHandledField($field)) {
            return;
        }

        $column = $this->handledColumn($field);
        $id = (string) $id;
        $row = $column !== null ? $this->scopedRow($id) : null;

        if ($column === null || $row === null || ! $this->shouldShowEditOnClick($column, $row)) {
            return;
        }

        $component = $this->component;
        data_set($component, "$field.{$id}", $value);

        $this->component->onPluginUpdated('editable', 'updated', compact('id', 'field', 'value'));

        $this->component->dispatch('pg:editable-close-'.$id);
    }

    /** @param  stdClass|TurbineColumn|array<string, mixed>  $column */
    private function shouldShowEditOnClick(stdClass|TurbineColumn|array $column, mixed $row): bool
    {
        $hasPermission = boolval(data_get($column, 'pluginData.editable.hasPermission', false));

        $appliedRules = collect((array) data_get($row, '__turbine_rules'))->where('apply', true);

        // Every rule carries every plugin's modifiers, so a later unrelated rule must not undo this flag.
        if ($appliedRules->contains(fn ($rule) => (bool) data_get($rule, 'fieldHideEditOnClick'))) {
            return false;
        }

        $editOnClickVisibility = data_get($appliedRules->last(), 'editOnClickVisibility');

        if ($editOnClickVisibility === 'hide') {
            return false;
        }

        if ($editOnClickVisibility === 'show') {
            return true;
        }

        return $hasPermission;
    }
}
