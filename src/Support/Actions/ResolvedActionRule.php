<?php

namespace PowerComponents\LivewirePowerGrid\Support\Actions;

use PowerComponents\LivewirePowerGrid\Plugins\PluginBase;

final readonly class ResolvedActionRule
{
    /**
     * @param  string|array<int, string>|null  $forAction
     * @param  array<array-key, mixed>  $attributes
     * @param  array<string, mixed>  $extra
     */
    public function __construct(
        public string|array|null $forAction = null,
        public bool $apply = false,
        public bool $applyLoop = false,
        public array $attributes = [],
        public bool $disable = false,
        public bool $hide = false,
        public ?string $slot = null,
        public ?string $replaceHtml = null,
        public string $toggleDetailView = '',
        public array $extra = [],
    ) {}

    /** Whether the when() or the unless() of a rule lets it apply to the row. A rule has only one condition. */
    public static function conditionPasses(mixed $rule, mixed $row): bool
    {
        $when = data_get($rule, 'rule.when');

        if (is_callable($when)) {
            return (bool) $when($row);
        }

        $unless = data_get($rule, 'rule.unless');

        return is_callable($unless) && ! $unless($row);
    }

    /**
     * @param  array<array-key, PluginBase>  $plugins
     */
    public static function fromRowRule(
        mixed $rule,
        mixed $row,
        ?object $loop,
        bool $defaultShowToggleDetail,
        array $plugins,
    ): self {
        $closureLoop = data_get($rule, 'rule.loop');
        $attributes = data_get($rule, 'rule.setAttribute');

        $apply = self::conditionPasses($rule, $row);
        $applyLoop = is_callable($closureLoop) ? (bool) $closureLoop($loop) : false;

        if (is_array($attributes) && isset($attributes['attribute'], $attributes['value']) && is_string($attributes['attribute'])) {
            $attributes = [$attributes['attribute'] => $attributes['value']];
        }

        $showToggleDetail = $apply && data_get($rule, 'rule.toggleDetailVisibility')
            ? data_get($rule, 'rule.toggleDetailVisibility') === 'show'
            : $defaultShowToggleDetail;

        /** @var array<string, mixed> $ruleArray */
        $ruleArray = (array) $rule;
        $pluginModifiers = [];
        foreach ($plugins as $plugin) {
            $pluginModifiers = array_merge($pluginModifiers, $plugin->processRuleModifiers($ruleArray, $apply));
        }

        $detailView = (array) data_get($rule, 'rule.detailView', []);
        $forAction = data_get($rule, 'forAction');

        /** @var array<array-key, mixed> $normalizedAttributes */
        $normalizedAttributes = is_array($attributes) ? $attributes : [];
        /** @var array<string, mixed> $extra */
        $extra = array_merge($pluginModifiers, $apply || $applyLoop ? $detailView : []);

        return new self(
            forAction: is_string($forAction) ? $forAction : null,
            apply: $apply,
            applyLoop: $applyLoop,
            attributes: $normalizedAttributes,
            disable: $apply && (bool) data_get($rule, 'rule.disable'),
            hide: $apply && (bool) data_get($rule, 'rule.hide'),
            toggleDetailView: theme_view($showToggleDetail ? 'toggle-detail' : 'no-toggle-detail'),
            extra: $extra,
        );
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromRowArray(array $data): self
    {
        $forAction = $data['forAction'] ?? null;
        $attributes = $data['attributes'] ?? [];

        return new self(
            forAction: is_string($forAction) ? $forAction : null,
            apply: (bool) ($data['apply'] ?? false),
            applyLoop: (bool) ($data['applyLoop'] ?? false),
            attributes: is_array($attributes) ? $attributes : [],
            disable: (bool) ($data['disable'] ?? false),
            hide: (bool) ($data['hide'] ?? false),
            toggleDetailView: is_string($data['toggleDetailView'] ?? null) ? $data['toggleDetailView'] : '',
        );
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromActionRule(array $data): self
    {
        $forAction = $data['action'] ?? null;
        $normalizedForAction = null;

        if (is_string($forAction)) {
            $normalizedForAction = $forAction;
        } elseif (is_array($forAction)) {
            $normalizedForAction = array_values(array_filter($forAction, 'is_string'));
        }

        $attributes = [];
        $setAttr = data_get($data, 'rule.setAttribute');

        if (is_array($setAttr) && $setAttr !== []) {
            /** @var array<string, mixed>|array<int, array<string, mixed>> $setAttr */
            $entries = isset($setAttr['attribute']) ? [$setAttr] : $setAttr;

            foreach ($entries as $entry) {
                if (is_array($entry) && isset($entry['attribute'], $entry['value']) && is_string($entry['attribute'])) {
                    $attributes[$entry['attribute']] = $entry['value'];
                }
            }
        }

        $slot = data_get($data, 'rule.slot');
        $replaceHtml = $data['replaceHtml'] ?? null;

        return new self(
            forAction: $normalizedForAction,
            apply: (bool) ($data['apply'] ?? false),
            attributes: $attributes,
            hide: (bool) data_get($data, 'rule.hide'),
            slot: is_scalar($slot) ? (string) $slot : null,
            replaceHtml: is_string($replaceHtml) && $replaceHtml !== '' ? $replaceHtml : null,
        );
    }

    public function matchesAction(string $action): bool
    {
        return is_array($this->forAction)
            ? in_array($action, $this->forAction, strict: true)
            : $this->forAction === $action;
    }

    public function appliesToRow(): bool
    {
        return $this->applyLoop || $this->apply;
    }

    /**
     * Preserves the exact array payload expected in `$row->__turbine_rules`.
     *
     * @return array<string, mixed>
     */
    public function toRowArray(): array
    {
        if ($this->appliesToRow()) {
            return [
                'forAction' => $this->forAction,
                'apply' => $this->apply,
                'applyLoop' => $this->applyLoop,
                'attributes' => $this->attributes !== [] ? $this->attributes : null,
                'disable' => $this->disable,
                'hide' => $this->hide,
                'toggleDetailView' => $this->toggleDetailView,
                ...$this->extra,
            ];
        }

        return [
            ...$this->extra,
            'toggleDetailView' => $this->toggleDetailView,
        ];
    }
}
