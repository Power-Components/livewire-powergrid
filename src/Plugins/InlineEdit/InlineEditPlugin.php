<?php

namespace PowerComponents\LivewirePowerGrid\Plugins\InlineEdit;

use Closure;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use PowerComponents\LivewirePowerGrid\Column;
use PowerComponents\LivewirePowerGrid\Plugins\PluginBase;
use PowerComponents\Turbine\Column as TurbineColumn;
use stdClass;

/**
 * Inline cell editing: Column::editable() / editableAs*(), validated with rules() and saved per cell.
 * Kept apart from EditablePlugin (editOnClick), so existing grids keep their behavior.
 * Rows are locked with the same Rule::editOnClick(...)->disable() / ->hide() rules.
 */
class InlineEditPlugin extends PluginBase
{
    public const array EDITORS = ['text', 'textarea', 'number', 'date', 'datetime', 'time', 'checkbox', 'toggle', 'dropdown', 'multiselect'];

    /** @var array<string, list<array{value: mixed, label: string}>> */
    private array $resolvedOptions = [];

    public static function boot(): void
    {
        Column::macro('editable', function (bool|Closure $when = true, ?Closure $after = null): Column {
            /** @var Column $this */
            return InlineEditPlugin::configure($this, ['editor' => 'text', 'when' => $when, 'after' => $after]);
        });

        foreach (['Text' => 'text', 'Textarea' => 'textarea', 'Number' => 'number', 'Date' => 'date', 'DateTime' => 'datetime', 'Time' => 'time', 'Checkbox' => 'checkbox', 'Toggle' => 'toggle'] as $suffix => $editor) {
            Column::macro('editableAs'.$suffix, function (bool|Closure $when = true, ?Closure $after = null) use ($editor): Column {
                /** @var Column $this */
                return InlineEditPlugin::configure($this, ['editor' => $editor, 'when' => $when, 'after' => $after]);
            });
        }

        foreach (['Dropdown' => 'dropdown', 'MultiSelect' => 'multiselect'] as $suffix => $editor) {
            Column::macro('editableAs'.$suffix, function (array|Closure $options = [], bool|Closure $when = true, ?Closure $after = null) use ($editor): Column {
                /** @var Column $this */
                return InlineEditPlugin::configure($this, ['editor' => $editor, 'options' => $options, 'when' => $when, 'after' => $after]);
            });
        }

        Column::macro('rules', function (array|Closure $rules): Column {
            /** @var Column $this */
            return InlineEditPlugin::configure($this, ['rules' => $rules]);
        });

        Column::macro('saveUsing', function (Closure $callback): Column {
            /** @var Column $this */
            return InlineEditPlugin::configure($this, ['saveUsing' => $callback]);
        });

        Column::macro('afterEdit', function (Closure $callback): Column {
            /** @var Column $this */
            return InlineEditPlugin::configure($this, ['after' => $callback]);
        });

        Column::macro('withoutEditorRules', function (): Column {
            /** @var Column $this */
            return InlineEditPlugin::configure($this, ['withoutEditorRules' => true]);
        });

        // After a save, re-render every cell of the row: for columns computed from the edited value.
        Column::macro('refreshRowOnEdit', function (bool $refresh = true): Column {
            /** @var Column $this */
            return InlineEditPlugin::configure($this, ['refreshRow' => $refresh]);
        });

    }

    /**
     * Merges inline-editor settings into the column, so rules() and the editor may be declared in any order.
     *
     * @param  array<string, mixed>  $settings
     */
    public static function configure(Column $column, array $settings): Column
    {
        $current = $column->pluginData['inlineEdit'] ?? [];
        $current = is_array($current) ? $current : [];

        if (array_key_exists('after', $settings) && $settings['after'] === null) {
            unset($settings['after']);
        }

        $column->pluginData['inlineEdit'] = array_merge($current, $settings);

        return $column;
    }

    /**
     * Rule::editOnClick() modifiers are registered by EditablePlugin; read them here too, since that plugin
     * is only active on grids that use editOnClick().
     *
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
        return 'inlineEdit';
    }

    public function isEnabled(): bool
    {
        return collect($this->component->declaredColumns())
            ->contains(fn ($column) => $this->handles($column));
    }

    /** @param  TurbineColumn|array<string, mixed>|stdClass  $column */
    public function handles(TurbineColumn|array|stdClass $column): bool
    {
        return self::editorOf($column) !== null;
    }

    public function scripts(): array
    {
        return [__DIR__.'/index.js'];
    }

    public function styles(): array
    {
        return [__DIR__.'/index.css'];
    }

    /** @param  TurbineColumn|array<string, mixed>|stdClass  $column */
    public function render(TurbineColumn|array|stdClass $column, mixed $row): ?string
    {
        return $this->renderInlineEditor($column, $row);
    }

    /**
     * Validates and saves one inline edit. Every call re-checks the row scope, the permission and the rules.
     *
     * @return array{ok: bool, error?: string}
     */
    public function inlineEdit(mixed $field = null, mixed $id = null, mixed $value = null): array
    {
        $column = is_string($field) ? $this->handledColumn($field) : null;
        $editor = $column !== null ? self::editorOf($column) : null;

        if ($column === null || $editor === null || ! is_scalar($id) || ! $this->isAcceptedShape($editor, $value)) {
            return $this->rejected(__('This value cannot be saved.'));
        }

        /** @var string $field */
        $record = $this->scopedRecord((string) $id);

        if (! is_object($record) && ! is_array($record)) {
            return $this->rejected(__('This row cannot be edited.'));
        }

        $rulesRow = (object) ['__turbine_rules' => $this->component->prepareActionRulesForRows($record)];

        if ($record instanceof Model) {
            // Reload by key: a joined datasource may have filled the scoped model with another table's columns.
            $record = $record->newQuery()->whereKey($id)->first() ?? $record;
        }

        if (! $this->canInlineEdit($column, $rulesRow, $record)) {
            return $this->rejected(__('This row cannot be edited.'));
        }

        $config = data_get($column, 'pluginData.inlineEdit');
        $config = is_array($config) ? $config : [];
        $value = $this->normalize($editor, $value);

        $validator = Validator::make(
            ['value' => $value],
            $this->validationRules($editor, $config, $column, $record),
            [],
            ['value' => self::text(data_get($column, 'title')) ?: $field],
        );

        if ($validator->fails()) {
            return $this->rejected((string) $validator->errors()->first('value'));
        }

        $saveUsing = $config['saveUsing'] ?? null;

        if ($saveUsing instanceof Closure) {
            $saveUsing($record, $value);
        } elseif ($record instanceof Model) {
            $attribute = $this->modelAttribute($field, $record);

            if ($attribute === null) {
                return $this->rejected(__('This value cannot be saved.'));
            }

            $record->setAttribute($attribute, $value);
            $record->save();
        } else {
            $this->component->onPluginUpdated('inlineEdit', 'updated', ['id' => (string) $id, 'field' => $field, 'value' => $value]);
        }

        $after = $config['after'] ?? null;

        if ($after instanceof Closure) {
            $after($record, $value);
        }

        $this->component->afterEdit($record, $field, $value);

        // Reload through the datasource (joins, computed selects) and send back only the edited cell, or its whole row.
        $this->component->renderCellPartial(
            $this->scopedRecord((string) $id),
            ($config['refreshRow'] ?? false) === true ? null : [$field],
        );

        return ['ok' => true];
    }

    /** @param  TurbineColumn|array<string, mixed>|stdClass  $column */
    public static function editorOf(TurbineColumn|array|stdClass $column): ?string
    {
        $editor = data_get($column, 'pluginData.inlineEdit.editor');

        return is_string($editor) && in_array($editor, self::EDITORS, true) ? $editor : null;
    }

    public function handlesZone(string $zone): bool
    {
        return $zone === 'top' && collect($this->component->declaredColumns())->contains(fn ($column) => self::editorOf($column) !== null);
    }

    /** One popover per table: cells only carry their params, which keeps the tbody partial small. */
    public function renderZone(string $zone): ?string
    {
        if (! $this->handlesZone($zone)) {
            return null;
        }

        /** @var view-string $viewName */
        $viewName = 'powergrid-plugins::InlineEdit.popover';

        return view($viewName, ['tableName' => $this->component->tableName])->render();
    }

    /**
     * Cell markup is built as a string: it renders once per editable cell, so it stays as small as possible.
     *
     * @param  TurbineColumn|array<string, mixed>|stdClass  $column
     */
    private function renderInlineEditor(TurbineColumn|array|stdClass $column, mixed $row): ?string
    {
        if (! $this->canInlineEdit($column, $row, $row)) {
            return null;
        }

        $editor = (string) self::editorOf($column);
        $field = self::text(data_get($column, 'dataField') ?: data_get($column, 'field'));
        $title = e(self::text(data_get($column, 'title')));
        $value = $this->editorValue($editor, $this->rawValue($row, $field));
        $display = data_get($row, self::text(data_get($column, 'field')));
        $display = match (true) {
            $display instanceof Htmlable => $display->toHtml(),
            is_scalar($display) || $display instanceof \Stringable => e((string) $display),
            default => '',
        };

        $params = [
            'id' => data_get($row, $this->component->realPrimaryKey),
            'field' => $field,
            'editor' => $editor,
            'value' => $value,
            'title' => self::text(data_get($column, 'title')),
        ];

        if ($editor === 'multiselect') {
            $params['options'] = $this->options($column);
        }

        if (data_get($column, 'pluginData.inlineEdit.refreshRow') === true) {
            $params['refreshRow'] = true;
        }

        $data = ' data-pg-edit="'.e((string) json_encode($params)).'" data-pg-table="'.e($this->component->tableName).'"';

        if ($editor === 'checkbox' || $editor === 'toggle') {
            $class = $editor === 'toggle'
                ? theme('inline_edit.toggle', 'pg-inline-toggle')
                : theme('inline_edit.checkbox', 'size-4 cursor-pointer rounded border-zinc-300 dark:border-zinc-600');

            return '<input type="checkbox"'.($editor === 'toggle' ? ' role="switch"' : '').' class="'.$class.'"'
                .($value ? ' checked' : '').' aria-label="'.$title.'"'.$data
                .' x-data x-on:click.stop x-on:change="$dispatch(\'pg-inline-commit\', { el: $el, value: $el.checked })">';
        }

        if ($editor === 'dropdown') {
            $current = is_scalar($value) ? (string) $value : '';
            $options = '<option value="">—</option>';

            foreach ($this->options($column) as $option) {
                $optionValue = is_bool($option['value']) ? (string) (int) $option['value'] : self::text($option['value']);
                $options .= '<option value="'.e($optionValue).'"'.($optionValue === $current ? ' selected' : '').'>'.e($option['label']).'</option>';
            }

            return '<div class="'.theme('inline_edit.dropdown', 'relative -mx-1.5 inline-flex max-w-full items-center gap-1 rounded-md px-1.5 py-0.5 hover:bg-zinc-100 has-[select:focus-visible]:outline-2 has-[select:focus-visible]:outline-accent dark:hover:bg-zinc-700/50').'">'
                .'<span class="whitespace-nowrap">'.$display.'</span>'
                .'<svg class="size-3.5 shrink-0 opacity-50" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M5.22 8.22a.75.75 0 0 1 1.06 0L10 11.94l3.72-3.72a.75.75 0 1 1 1.06 1.06l-4.25 4.25a.75.75 0 0 1-1.06 0L5.22 9.28a.75.75 0 0 1 0-1.06Z" clip-rule="evenodd"/></svg>'
                .'<select class="absolute inset-0 size-full cursor-pointer opacity-0" aria-label="'.$title.'"'.$data
                .' x-data x-on:click.stop x-on:change="$dispatch(\'pg-inline-commit\', { el: $el, value: $el.value })">'.$options.'</select>'
                .'</div>';
        }

        // Free text wraps like a paragraph; numbers, dates and times stay on one line.
        $wrap = in_array($editor, ['text', 'textarea'], true) ? ' whitespace-normal break-words' : ' whitespace-nowrap';

        return '<button type="button" class="'.theme('inline_edit.display', '-mx-1.5 -my-0.5 block min-h-7 w-[calc(100%+0.75rem)] cursor-pointer rounded-md px-1.5 py-0.5 text-left hover:bg-zinc-100 focus-visible:outline-2 focus-visible:outline-accent data-[pg-editing]:bg-zinc-100 dark:hover:bg-zinc-700/50 dark:data-[pg-editing]:bg-zinc-700/50').$wrap.'"'
            .' aria-label="'.e(trim(__('Edit').' '.self::text(data_get($column, 'title')))).'"'.$data
            .' x-data x-on:click.stop="$dispatch(\'pg-inline-edit\', $el)">'.$display.'</button>';
    }

    /** @param  TurbineColumn|array<string, mixed>|stdClass  $column */
    private function canInlineEdit(TurbineColumn|array|stdClass $column, mixed $rulesRow, mixed $record): bool
    {
        $appliedRules = collect((array) data_get($rulesRow, '__turbine_rules'))->where('apply', true);

        if ($appliedRules->contains(fn ($rule) => (bool) data_get($rule, 'fieldHideEditOnClick'))
            || data_get($appliedRules->last(), 'editOnClickVisibility') === 'hide') {
            return false;
        }

        $when = data_get($column, 'pluginData.inlineEdit.when', true);

        return $when instanceof Closure ? (bool) $when($record) : (bool) $when;
    }

    private function isAcceptedShape(string $editor, mixed $value): bool
    {
        if ($editor === 'multiselect') {
            return $value === null || (is_array($value) && array_is_list($value) && collect($value)->every(fn ($item) => is_scalar($item)));
        }

        return $value === null || is_scalar($value);
    }

    private function normalize(string $editor, mixed $value): mixed
    {
        if ($value === '' && ! in_array($editor, ['text', 'textarea'], true)) {
            return null;
        }

        if (in_array($editor, ['checkbox', 'toggle'], true) && $value !== null) {
            return filter_var($value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) ?? $value;
        }

        return $value;
    }

    /**
     * @param  array<mixed>  $config
     * @param  TurbineColumn|array<string, mixed>|stdClass  $column
     * @return array<string, list<mixed>>
     */
    private function validationRules(string $editor, array $config, TurbineColumn|array|stdClass $column, mixed $record): array
    {
        $userRules = $config['rules'] ?? [];
        $userRules = $userRules instanceof Closure ? $userRules($record) : $userRules;
        $userRules = is_string($userRules) ? explode('|', $userRules) : array_values((array) $userRules);

        $editorRules = [];
        $itemRules = [];

        // Formats are always checked: a datetime or time that cannot be parsed must never reach the model.
        $format = ['datetime' => 'date_format:Y-m-d H:i', 'time' => 'date_format:H:i'][$editor] ?? null;

        if ($format !== null) {
            $editorRules[] = $format;
        }

        if (! ($config['withoutEditorRules'] ?? false)) {
            $allowed = fn () => collect($this->options($column))->pluck('value')
                ->merge(array_values(array_filter((array) data_get($record, $this->attributeName(self::text(data_get($column, 'dataField') ?: data_get($column, 'field')))), 'is_scalar')))
                ->map(fn ($value) => is_bool($value) ? (int) $value : $value)
                ->all();

            match ($editor) {
                'text', 'textarea' => $editorRules[] = 'string',
                'number' => $editorRules[] = 'numeric',
                'date' => $editorRules[] = 'date_format:Y-m-d',
                'checkbox', 'toggle' => $editorRules[] = 'boolean',
                'dropdown' => $editorRules[] = Rule::in($allowed()),
                'multiselect' => [$editorRules[] = 'array', $itemRules[] = Rule::in($allowed())],
                default => null,
            };
        }

        if ($editorRules === []) {
            return ['value' => $userRules];
        }

        // A null value skips the editor checks; the user's own `required` decides whether a cell may be empty.
        $rules = ['value' => in_array('required', $userRules, true)
            ? [...$userRules, ...$editorRules]
            : [...$userRules, 'nullable', ...$editorRules]];

        if ($itemRules !== []) {
            $rules['value.*'] = $itemRules;
        }

        return $rules;
    }

    /**
     * @param  TurbineColumn|array<string, mixed>|stdClass  $column
     * @return list<array{value: mixed, label: string}>
     */
    private function options(TurbineColumn|array|stdClass $column): array
    {
        $key = self::text(data_get($column, 'field'));

        if (isset($this->resolvedOptions[$key])) {
            return $this->resolvedOptions[$key];
        }

        $options = data_get($column, 'pluginData.inlineEdit.options', []);
        $options = $options instanceof Closure ? $options() : $options;
        $options = is_iterable($options) ? collect($options) : collect();

        $isTyped = $options->isNotEmpty() && $options->every(fn ($option) => is_array($option) && array_key_exists('value', $option));

        $normalized = $isTyped
            ? $options->map(fn (array $option) => ['value' => $option['value'], 'label' => strval($option['label'] ?? $option['value'])])
            : $options->map(fn ($label, $value) => ['value' => $value, 'label' => strval($label)]);

        return $this->resolvedOptions[$key] = array_values($normalized->all());
    }

    private function rawValue(mixed $row, string $field): mixed
    {
        $value = data_get($row, $this->attributeName($field)) ?? data_get($row, $field);

        return is_string($value) ? html_entity_decode($value, ENT_QUOTES, 'UTF-8') : $value;
    }

    private function editorValue(string $editor, mixed $value): mixed
    {
        if ($value instanceof \BackedEnum) {
            return $value->value;
        }

        if ($value instanceof \DateTimeInterface) {
            return $value->format(['date' => 'Y-m-d', 'datetime' => 'Y-m-d H:i', 'time' => 'H:i'][$editor] ?? 'Y-m-d H:i:s');
        }

        return match ($editor) {
            'date' => is_string($value) ? substr($value, 0, 10) : $value,
            'datetime' => is_string($value) ? str_replace('T', ' ', substr($value, 0, 16)) : $value,
            'time' => is_string($value) ? substr($value, 0, 5) : $value,
            'checkbox', 'toggle' => (bool) $value,
            'multiselect' => $this->listValue($value),
            default => $value,
        };
    }

    /** @return list<mixed> */
    private function listValue(mixed $value): array
    {
        $value = is_string($value) ? json_decode($value, true) : $value;

        return is_array($value) ? array_values($value) : [];
    }

    private static function text(mixed $value): string
    {
        return is_scalar($value) || $value instanceof \Stringable ? (string) $value : '';
    }

    /** "dishes.name" on the current table reads and saves as "name". */
    private function attributeName(string $field): string
    {
        $prefix = $this->component->currentTable.'.';

        return str_starts_with($field, $prefix) ? substr($field, strlen($prefix)) : $field;
    }

    private function modelAttribute(string $field, Model $model): ?string
    {
        $prefix = $model->getTable().'.';
        $attribute = str_starts_with($field, $prefix) ? substr($field, strlen($prefix)) : $this->attributeName($field);

        // Relations, aliases and the key itself need a saveUsing() callback.
        if ($attribute === '' || str_contains($attribute, '.') || $attribute === $model->getKeyName()) {
            return null;
        }

        return $attribute;
    }

    /** @return array{ok: false, error: string} */
    private function rejected(string $error): array
    {
        $this->component->skipRender();

        return ['ok' => false, 'error' => $error];
    }
}
