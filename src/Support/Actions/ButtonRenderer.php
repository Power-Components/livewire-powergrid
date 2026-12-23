<?php

namespace PowerComponents\LivewirePowerGrid\Support\Actions;

use PowerComponents\LivewirePowerGrid\ActionGroup;
use PowerComponents\LivewirePowerGrid\Support\IconRenderer;
use PowerComponents\Turbine\Button;

final class ButtonRenderer
{
    /**
     * @param  array<int, array<string, mixed>>  $rules
     * @return array<string, mixed>
     *
     * @throws \Throwable
     */
    public static function resolve(Button $button, object $row, array $rules): array
    {
        if (! self::isAllowed($button, $row)) {
            return ['hidden' => true, 'replaceHtml' => ''];
        }

        if (($customView = self::resolveView($button, $row)) !== null) {
            return $customView;
        }

        $resolved = self::applyRules($button, $rules);

        if ($resolved['hidden']) {
            return ['hidden' => true, 'replaceHtml' => ''];
        }

        return [
            'hidden' => false,
            'action' => $button->action,
            'tag' => $button->tag ?? 'button',
            'slot' => $resolved['slot'],
            'iconHtml' => self::renderIcon($button),
            'attributes' => $resolved['attributes'],
            'replaceHtml' => $resolved['replaceHtml'],
        ];
    }

    /**
     * @param  array<int, array<string, mixed>>  $rules
     * @return array<string, mixed>
     *
     * @throws \Throwable
     */
    public static function resolveGroup(ActionGroup $group, object $row, array $rules): array
    {
        $items = [];

        foreach ($group->buttons as $button) {
            $action = self::resolve($button, $row, $rules);

            if ($action['hidden']) {
                continue;
            }

            if (is_array($action['attributes'] ?? null)) {
                $action['attributes'] += ['role' => 'menuitem', 'tabindex' => '-1'];
            }

            $items[] = self::html([$action]);
        }

        if ($items === []) {
            return ['hidden' => true, 'replaceHtml' => ''];
        }

        /** @var view-string $view */
        $view = theme_view('table.action-group');

        return [
            'hidden' => false,
            'replaceHtml' => view($view, [
                'label' => $group->label,
                'iconHtml' => IconRenderer::render((string) $group->icon, $group->iconAttributes),
                'items' => $items,
            ])->render(),
        ];
    }

    private static function isAllowed(Button $button, object $row): bool
    {
        $can = $button->can instanceof \Closure
            ? ($button->can)($row)
            : $button->can;

        return (bool) $can;
    }

    /**
     * @return array{hidden: false, replaceHtml: string}|null
     *
     * @throws \Throwable
     */
    private static function resolveView(Button $button, object $row): ?array
    {
        if (empty($button->view)) {
            return null;
        }

        return [
            'hidden' => false,
            'replaceHtml' => view($button->view, ['action' => $button, 'row' => $row])->render(),
        ];
    }

    /**
     * @param  array<int, array<string, mixed>>  $rules
     * @return array{hidden: bool, attributes: array<array-key, mixed>, slot: mixed, replaceHtml: string}
     */
    private static function applyRules(Button $button, array $rules): array
    {
        $attributes = $button->attributes;
        $slot = $button->slot;
        $replaceHtml = '';
        $hidden = false;

        foreach ($rules as $ruleData) {
            $rule = ResolvedActionRule::fromActionRule($ruleData);

            if (! $rule->apply || ! $rule->matchesAction($button->action)) {
                continue;
            }

            if ($rule->hide) {
                $hidden = true;
                break;
            }

            if ($rule->replaceHtml !== null) {
                $replaceHtml = $rule->replaceHtml;
            }

            foreach ($rule->attributes as $attributeKey => $value) {
                $attributes[$attributeKey] = $value;
            }

            if ($rule->slot !== null) {
                $slot = $rule->slot;
            }
        }

        return [
            'hidden' => $hidden,
            'attributes' => $attributes,
            'slot' => $slot,
            'replaceHtml' => $replaceHtml,
        ];
    }

    private static function renderIcon(Button $button): string
    {
        return ! empty($button->icon)
            ? IconRenderer::render($button->icon, $button->iconAttributes)
            : '';
    }

    /**
     * @param  array<int, array<string, mixed>>  $actions
     */
    public static function html(array $actions): string
    {
        $html = '';

        foreach ($actions as $action) {
            $replaceHtml = $action['replaceHtml'] ?? '';

            if (is_string($replaceHtml) && $replaceHtml !== '') {
                $html .= $replaceHtml;

                continue;
            }

            $tag = $action['tag'] ?? 'button';
            $tag = is_string($tag) ? $tag : 'button';

            $attributePairs = [];
            $attributes = $action['attributes'] ?? [];
            if (is_array($attributes)) {
                foreach ($attributes as $key => $value) {
                    $attributePairs[] = $key.'="'.e(is_scalar($value) ? (string) $value : '').'"';
                }
            }

            $iconHtml = $action['iconHtml'] ?? '';
            $slot = $action['slot'] ?? '';

            $html .= '<'.$tag.' '.implode(' ', $attributePairs).'>'
                .(is_string($iconHtml) ? $iconHtml : '')
                .(is_string($slot) ? $slot : '')
                .'</'.$tag.'>';
        }

        return $html;
    }
}
