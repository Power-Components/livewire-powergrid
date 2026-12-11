<?php

namespace PowerComponents\LivewirePowerGrid\Themes\Components;

class Cols
{
    use HasProperties;

    public function div(string $div): self
    {
        $this->properties['div'] = $div;

        return $this;
    }

    public function resizeHandle(string $resizeHandle): self
    {
        $this->properties['resizeHandle'] = $resizeHandle;

        return $this;
    }

    public function resizeLine(string $resizeLine): self
    {
        $this->properties['resizeLine'] = $resizeLine;

        return $this;
    }
}
