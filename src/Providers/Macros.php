<?php

namespace PowerComponents\LivewirePowerGrid\Providers;

use Illuminate\Container\Container;
use Illuminate\Pagination\{LengthAwarePaginator, Paginator};
use Illuminate\Support\Js;
use InvalidArgumentException;
use Laravel\Scout\{Builder, Builder as ScoutBuilder};
use Laravel\Scout\Contracts\PaginatesEloquentModels;
use Laravel\Scout\Engines\Engine;
use PowerComponents\LivewirePowerGrid\{Button, Column};
use PowerComponents\LivewirePowerGrid\PowerGridComponent;
use PowerComponents\Turbine\{Button as TurbineButton, Column as TurbineColumn, Turbine};
use PowerComponents\Turbine\Components\Rules\RuleActions;

class Macros
{
    public static function columns(): void
    {
        Column::macro('summarize', function (string $operation, string $label, bool $header = false, bool $footer = true): TurbineColumn {
            /** @var Column $this */
            $operation = strtolower($operation);

            if (! in_array($operation, ['sum', 'count', 'avg', 'min', 'max'], true)) {
                throw new InvalidArgumentException("Unknown summarize operation [{$operation}]. Use sum, count, avg, min, or max.");
            }

            $props = $this->properties;
            data_set($props, "summarize.{$operation}.label", $label);
            data_set($props, "summarize.{$operation}.header", $header);
            data_set($props, "summarize.{$operation}.footer", $footer);
            /** @var array<string, mixed> $props */
            $this->properties = $props;

            return $this;
        });

        Column::macro('withSummary', function (string $key, string $label, \Closure $using, bool $header = false, bool $footer = true): TurbineColumn {
            /** @var Column $this */
            $props = $this->properties;
            data_set($props, "summarize.custom.{$key}.label", $label);
            data_set($props, "summarize.custom.{$key}.header", $header);
            data_set($props, "summarize.custom.{$key}.footer", $footer);
            /** @var array<string, mixed> $props */
            $this->properties = $props;

            // Closure kept out of $properties (not serializable); resolved server-side.
            $this->summaryCallbacks[$key] = $using;

            return $this;
        });

        Column::macro('searchableRaw', function (string $sql = ''): TurbineColumn {
            /** @var Column $this */
            $field = $this->dataField ?: $this->field;

            $this->rawQueries[] = [
                'method' => 'orWhereRaw',
                'sql' => $sql,
                'bindings' => [function (PowerGridComponent $component) use ($field): string {
                    $search = $component->applyBeforeSearch($field, $component->search);

                    return "%$search%";
                }],
                'enabled' => function (PowerGridComponent $component) {
                    return filled($component->search);
                },
            ];

            return $this;
        });

        Column::macro('searchableJson', function (string $tableName): TurbineColumn {
            $this->rawQueries[] = [
                'method' => 'orWhereRaw',
                'sql' => function () use ($tableName) {
                    /** @var string $driver */
                    $driver = config('database.default');
                    $connection = config("database.connections.{$driver}.driver");

                    $quote = $connection === 'pgsql' ? '"' : '`';

                    if ($tableName) {
                        return "LOWER({$quote}{$tableName}{$quote}.{$quote}{$this->dataField}{$quote}) like ?";
                    }

                    return "LOWER({$quote}{$this->dataField}{$quote}) like ?";
                },
                'bindings' => [function (PowerGridComponent $component) {
                    $search = htmlspecialchars($component->search, ENT_QUOTES | ENT_HTML5, 'UTF-8');

                    return '%'.strtolower($search).'%';
                }],
                'enabled' => function (PowerGridComponent $component) {
                    return filled($component->search);
                },
            ];

            return $this;
        });

        Column::macro('naturalSort', function (bool $when = false, ?string $tableName = null): TurbineColumn {
            /** @var Column $this */
            $this->enableSort();

            if ($when) {
                $this->rawQueries[] = [
                    'method' => 'orderByRaw',
                    'sql' => $tableName
                        ? Turbine::sortStringAsNumber("`$tableName`.`$this->dataField`")
                        : Turbine::sortStringAsNumber($this->dataField),
                    'bindings' => [],
                ];
            }

            return $this;
        });
    }

    public static function actions(): void
    {
        Button::macro('class', function (string $classes): TurbineButton {
            $this->attributes([
                'class' => $classes,
            ]);

            return $this;
        });

        Button::macro('call', function (string $method, array $params): TurbineButton {
            $this->attributes([
                'wire:click' => '$call('.Js::from($method).', '.Js::from($params).')',
            ]);

            $this->eventMeta = ['type' => 'call', 'method' => $method, 'params' => $params];

            return $this;
        });

        Button::macro('dispatch', function (string $event, array $params): TurbineButton {
            $this->attributes([
                'wire:click' => '$dispatch('.Js::from($event).', '.Js::from($params).')',
            ]);

            $this->eventMeta = ['type' => 'dispatch', 'event' => $event, 'params' => $params];

            return $this;
        });

        Button::macro('dispatchTo', function (string $component, string $event, array $params): TurbineButton {
            $this->attributes([
                'wire:click' => '$dispatchTo('.Js::from($component).', '.Js::from($event).', '.Js::from($params).')',
            ]);

            $this->eventMeta = ['type' => 'dispatchTo', 'to' => $component, 'event' => $event, 'params' => $params];

            return $this;
        });

        Button::macro('dispatchSelf', function (string $event, array $params): TurbineButton {
            $this->attributes([
                'wire:click' => '$dispatchSelf('.Js::from($event).', '.Js::from($params).')',
            ]);

            $this->eventMeta = ['type' => 'dispatchSelf', 'event' => $event, 'params' => $params];

            return $this;
        });

        Button::macro('parent', function (string $method, array $params): TurbineButton {
            // The name is spliced into the expression as code, so it must be a plain identifier.
            if (preg_match('/^[A-Za-z_$][\w$]*$/', $method) !== 1) {
                throw new InvalidArgumentException("Invalid parent method name [{$method}].");
            }

            $this->attributes([
                'wire:click' => "\$parent.{$method}(".Js::from($params).')',
            ]);

            $this->eventMeta = ['type' => 'parent', 'method' => $method, 'params' => $params];

            return $this;
        });

        Button::macro('openModal', function (string $component, array $params): TurbineButton {
            $encoded = Js::from([
                'component' => $component,
                'arguments' => $params,
            ]);

            $this->attributes([
                'wire:click' => "\$dispatch('openModal', $encoded)",
            ]);

            $this->eventMeta = ['type' => 'modal', 'component' => $component, 'params' => $params];

            return $this;
        });

        Button::macro('disable', function (bool $disable = true): TurbineButton {
            if ($disable) {
                $this->attributes([
                    'disabled' => 'disabled',
                ]);
            }

            return $this;
        });

        Button::macro('tooltip', function (string $value): TurbineButton {
            $this->attributes([
                'title' => $value,
            ]);

            return $this;
        });

        Button::macro('route', function (string $route, array $params, string $target = '_self'): TurbineButton {
            $this->tag('a');

            $href = route($route, $params);

            $this->attributes([
                'href' => $href,
                'target' => $target,
            ]);

            $this->eventMeta = ['type' => 'link', 'href' => $href, 'target' => $target];

            return $this;
        });

        Button::macro('id', function (?string $id = null): TurbineButton {
            $this->attributes([
                'id' => $id,
            ]);

            return $this;
        });

        Button::macro('can', function (bool|\Closure $closure): TurbineButton {
            $this->can = $closure;

            return $this;
        });

        Button::macro('confirm', function (?string $message = null, bool $danger = false): TurbineButton {
            $message ??= trans('livewire-powergrid::datatable.buttons_macros.confirm.message');

            $this->attributes([
                ...($danger ? ['data-pg-confirm-danger' => 'true'] : []),
                'wire:confirm' => $message,
            ]);

            // Turbine's JSON envelope drops `wire:*` attributes: other front-ends read the confirmation from here.
            $this->confirm = $message;
            $this->confirmIsPrompt = false;

            return $this;
        });

        Button::macro('confirmPrompt', function (?string $message = null, string $confirmValue = 'Confirm', bool $danger = false): TurbineButton {
            $confirmValue = trim($confirmValue);
            $message = $message ?? trans('livewire-powergrid::datatable.buttons_macros.confirm_prompt.message', ['confirmValue' => $confirmValue]);

            $this->attributes([
                ...($danger ? ['data-pg-confirm-danger' => 'true'] : []),
                'wire:confirm.prompt' => "$message | $confirmValue",
            ]);

            $this->confirm = $message;
            $this->confirmIsPrompt = true;

            // Not in Turbine 0.17.4, the oldest version allowed.
            if (property_exists($this, 'confirmValue')) {
                $this->confirmValue = $confirmValue;
            }

            return $this;
        });

        Button::macro('toggleDetail', function (int|string $rowId): TurbineButton {
            $this->attributes([
                'wire:click' => 'toggleDetail('.Js::from((string) $rowId).')',
            ]);

            $this->eventMeta = ['type' => 'toggleDetail', 'rowId' => $rowId];

            return $this;
        });

        RuleActions::macro('dispatch', function (string $event, array $params) {
            $params = Js::from($params);

            $value = '$dispatch('.Js::from($event).", {$params})";

            $this->setAttribute('wire:click', $value);

            return $this;
        });

        RuleActions::macro('disable', function () {
            $this->setAttribute('disabled', 'disabled');

            return $this;
        });
    }

    public static function builder(): void
    {
        if (class_exists(ScoutBuilder::class)) {
            Builder::macro('paginateSafe', function ($perPage = null, $pageName = 'page', $page = null) {
                /** @var Engine $engine */
                $engine = $this->engine();

                if ($engine instanceof PaginatesEloquentModels) {
                    return $engine->paginate($this, $perPage, $page)->appends('query', $this->query);
                }

                $page = $page ?: Paginator::resolveCurrentPage($pageName);

                $perPage = $perPage ?: $this->model->getPerPage();

                $results = $this->model->newCollection(
                    $engine->map(
                        $this,
                        $rawResults = $engine->paginate($this, $perPage, $page),
                        $this->model
                    )->all()
                );

                return Container::getInstance()->makeWith(LengthAwarePaginator::class, [
                    'items' => $results,
                    'total' => $engine->getTotalCount($rawResults),
                    'perPage' => $perPage,
                    'currentPage' => $page,
                    'options' => [
                        'path' => Paginator::resolveCurrentPath(),
                        'pageName' => $pageName,
                    ],
                ])->appends('query', $this->query);
            });
        }
    }
}
