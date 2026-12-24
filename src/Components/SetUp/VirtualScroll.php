<?php

namespace PowerComponents\LivewirePowerGrid\Components\SetUp;

use PowerComponents\Turbine\Contracts\Definition;

/**
 * SetUp builder for large tables: the body scrolls over every record, but only the visible rows are rendered.
 *
 *   PowerGrid::virtualScroll()          // as tall as 70% of the screen
 *   PowerGrid::virtualScroll('600px')   // any CSS length
 */
final class VirtualScroll implements Definition
{
    public string $name = 'virtualScroll';

    public function __construct(public string $height = '70vh') {}
}
