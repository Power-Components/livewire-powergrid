<?php

use PowerComponents\LivewirePowerGrid\Button;
use PowerComponents\LivewirePowerGrid\Facades\Rule;
use PowerComponents\Turbine\Components\Rules\RuleManager;

it('registers Blade and Livewire rule modifiers in PowerGrid', function () {
    expect(RuleManager::applicableModifiers())->toEqualCanonicalizing([
        'bladeComponent',
        'detailView',
        'disable',
        'dispatch',
        'dispatchTo',
        'editOnClickVisibility',
        'emit',
        'fieldHideEditOnClick',
        'fieldHideToggleable',
        'hide',
        'loop',
        'redirect',
        'rowClasses',
        'setAttribute',
        'slot',
        'toggleDetailVisibility',
        'toggleableVisibility',
    ]);
});

it('exercises Blade and Livewire rule modifiers on Rule::button and Rule::rows', function () {
    $bladeRule = Rule::button('edit')
        ->when(fn () => true)
        ->bladeComponent('components.custom', ['id' => 1]);

    $slotRule = Rule::button('edit')
        ->when(fn () => true)
        ->slot('custom-slot');

    $dispatchRule = Rule::button('edit')
        ->when(fn () => true)
        ->dispatch('edit-item', ['id' => 1]);

    $detailRule = Rule::rows()
        ->when(fn () => true)
        ->detailView('components.detail', ['extra' => true]);

    $loopRule = Rule::rows()
        ->loop(fn ($loop) => $loop->index === 0)
        ->setAttribute('class', 'bg-yellow-50');

    expect($bladeRule->rule['bladeComponent'])->toBe(['component' => 'components.custom', 'params' => ['id' => 1]])
        ->and($slotRule->rule['slot'])->toBe('custom-slot')
        ->and(json_encode($dispatchRule->rule['setAttribute']))->toContain('wire:click', '$dispatch')
        ->and($detailRule->rule['detailView'])->toBe(['detailView' => 'components.detail', 'options' => ['extra' => true]])
        ->and($loopRule->rule['loop'])->toBeCallable();
});

it('uses PowerGrid Livewire Button macros over Turbine agnostic defaults', function () {
    $button = Button::make('edit')->dispatch('edit-row', ['id' => 1]);

    expect($button->attributes)->toHaveKey('wire:click')
        ->and($button->attributes['wire:click'])->toContain('$dispatch')
        ->and($button->eventMeta)->toBe(['type' => 'dispatch', 'event' => 'edit-row', 'params' => ['id' => 1]]);
});
