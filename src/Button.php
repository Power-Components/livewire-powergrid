<?php

namespace PowerComponents\LivewirePowerGrid;

/**
 * @see \PowerComponents\Turbine\Button
 *
 * @method static confirm(?string $message = null, bool $danger = false) `danger: true` paints the dialog's Confirm button red
 * @method static confirmPrompt(?string $message = null, string $confirmValue = 'Confirm', bool $danger = false)
 */
class Button extends \PowerComponents\Turbine\Button
{
    /**
     * Row or header actions in a dropdown ("⋯") instead of side by side.
     *
     * @param  list<\PowerComponents\Turbine\Button>  $buttons
     */
    public static function group(array $buttons): ActionGroup
    {
        $group = new ActionGroup('group');
        $group->buttons = $buttons;

        return $group;
    }
}
