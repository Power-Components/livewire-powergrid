<?php

namespace PowerComponents\LivewirePowerGrid\Themes\Components;

class Layout
{
    use HasProperties;

    /** Background of sticky body rows that have none of their own, as `--pg-sticky-bg` on the table; header cells take the thead background. */
    public function sticky(string $sticky): self
    {
        $this->properties['sticky'] = $sticky;

        return $this;
    }

    public function wrapper(string $wrapper): self
    {
        $this->properties['wrapper'] = $wrapper;

        return $this;
    }

    public function card(string $card): self
    {
        $this->properties['card'] = $card;

        return $this;
    }

    // Header
    public function container(string $container): self
    {
        $this->properties['container'] = $container;

        return $this;
    }

    public function subContainer(string $subContainer): self
    {
        $this->properties['subContainer'] = $subContainer;

        return $this;
    }

    public function actionsContainer(string $actionsContainer): self
    {
        $this->properties['actionsContainer'] = $actionsContainer;

        return $this;
    }

    public function actions(string $actions): self
    {
        $this->properties['actions'] = $actions;

        return $this;
    }

    // Table
    public function table(string $table): self
    {
        $this->properties['table'] = $table;

        return $this;
    }

    public function thead(string $thead): self
    {
        $this->properties['thead'] = $thead;

        return $this;
    }

    public function tbody(string $tbody): self
    {
        $this->properties['tbody'] = $tbody;

        return $this;
    }

    public function tr(string $tr): self
    {
        $this->properties['tr'] = $tr;

        return $this;
    }

    public function theadTr(string $theadTr): self
    {
        $this->properties['theadTr'] = $theadTr;

        return $this;
    }

    public function emptyState(string $emptyState): self
    {
        $this->properties['emptyState'] = $emptyState;

        return $this;
    }

    public function trClickable(string $trClickable): self
    {
        $this->properties['trClickable'] = $trClickable;

        return $this;
    }

    public function trStriped(string $trStriped): self
    {
        $this->properties['trStriped'] = $trStriped;

        return $this;
    }

    public function trNotStriped(string $trNotStriped): self
    {
        $this->properties['trNotStriped'] = $trNotStriped;

        return $this;
    }

    public function th(string $th): self
    {
        $this->properties['th'] = $th;

        return $this;
    }

    public function thActions(string $thActions): self
    {
        $this->properties['thActions'] = $thActions;

        return $this;
    }

    public function td(string $td): self
    {
        $this->properties['td'] = $td;

        return $this;
    }

    public function tdActions(string $tdActions): self
    {
        $this->properties['tdActions'] = $tdActions;

        return $this;
    }

    // Footer
    public function select(string $select): self
    {
        $this->properties['select'] = $select;

        return $this;
    }
}
