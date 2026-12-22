<?php

namespace PowerComponents\LivewirePowerGrid;

/**
 * @see \PowerComponents\Turbine\Button
 */
class Button extends \PowerComponents\Turbine\Button
{
    /**
     * Row actions in a dropdown ("⋯") instead of side by side.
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
