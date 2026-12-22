<?php

namespace PowerComponents\LivewirePowerGrid;

use PowerComponents\Turbine\Button as TurbineButton;

/**
 * Row actions shown in a dropdown ("⋯") instead of side by side.
 *
 *     Button::group([Button::add('duplicate')..., Button::add('delete')...])->label('More')
 *
 * Each button keeps its own action rules and `can()`; a group whose buttons are all hidden is not rendered.
 * It extends Button only so Turbine's action collection accepts it; create it with Button::group().
 */
final class ActionGroup extends Button
{
    public string $label = '';

    public ?string $icon = 'livewire-powergrid::icons.ellipsis-vertical';

    /** @var array<string, mixed> */
    public array $iconAttributes = ['class' => 'w-5 h-5'];

    /** @var list<TurbineButton> */
    public array $buttons = [];

    /** Text next to the trigger icon. Without it, the trigger is icon-only (labelled "Actions" for screen readers). */
    public function label(string $label): self
    {
        $this->label = $label;

        return $this;
    }

    /** @param  array<string, mixed>  $attributes */
    public function icon(string $icon, array $attributes = []): self
    {
        $this->icon = $icon;
        $this->iconAttributes = $attributes;

        return $this;
    }
}
