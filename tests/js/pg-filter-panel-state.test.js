import test from 'node:test'
import assert from 'node:assert/strict'

import {
    computePanelGeometry,
    countActiveFilterPills,
    extractDraftPath,
    isModelAttributeName,
    normalizeDraftContainer,
    readInputValue,
    setNestedDraftValue,
} from '../../resources/js/components/pg-filter-panel-state.js'

test('normalizeDraftContainer converts null, undefined, arrays, and primitives to {}', () => {
    assert.deepEqual(normalizeDraftContainer(null), {})
    assert.deepEqual(normalizeDraftContainer(undefined), {})
    assert.deepEqual(normalizeDraftContainer([]), {})
    assert.deepEqual(normalizeDraftContainer('bad'), {})

    const existing = { name: { value: 'a' } }
    assert.equal(normalizeDraftContainer(existing), existing)
})

test('countActiveFilterPills counts unique fields excluding filterBuilder and collapsing _start/_end', () => {
    const count = countActiveFilterPills([
        { field: 'name', label: 'Name' },
        { field: 'price_start', label: 'Price' },
        { field: 'price_end', label: 'Price' },
        { field: 'status', source: 'filterBuilder' },
        { field: '' },
    ])

    assert.equal(count, 2)
})

test('computePanelGeometry returns sheet mode below 768px and clamped desktop geometry above', () => {
    assert.deepEqual(
        computePanelGeometry({
            triggerRect: { top: 20, bottom: 50, right: 300 },
            panelHeight: 200,
            columns: 2,
            viewportWidth: 640,
            viewportHeight: 800,
        }),
        { sheet: true },
    )

    const desktop = computePanelGeometry({
        triggerRect: { top: 50, bottom: 80, right: 600 },
        panelHeight: 250,
        columns: 2,
        viewportWidth: 1280,
        viewportHeight: 800,
    })

    assert.deepEqual(desktop, {
        sheet: false,
        width: 512,
        left: 88,
        top: 88,
        maxHeight: 704,
    })

    const flipped = computePanelGeometry({
        triggerRect: { top: 500, bottom: 530, right: 200 },
        panelHeight: 300,
        columns: 1,
        viewportWidth: 1280,
        viewportHeight: 600,
    })

    assert.deepEqual(flipped, {
        sheet: false,
        width: 320,
        left: 8,
        top: 192,
        maxHeight: 484,
    })
})

test('isModelAttributeName and extractDraftPath resolve data-pg-draft and wire:model/x-model paths', () => {
    assert.equal(isModelAttributeName('wire:model'), true)
    assert.equal(isModelAttributeName('wire:model.live.debounce.300ms'), true)
    assert.equal(isModelAttributeName('x-model.lazy'), true)
    assert.equal(isModelAttributeName('data-name'), false)

    assert.equal(extractDraftPath('calories.value.start', []), 'calories.value.start')
    assert.equal(
        extractDraftPath(null, [
            { name: 'type', value: 'text' },
            { name: 'wire:model.defer', value: 'draftFilters.name.value' },
        ]),
        'name.value',
    )
    assert.equal(
        extractDraftPath(null, [{ name: 'wire:model', value: 'draftFilters' }]),
        null,
    )
})

test('setNestedDraftValue initializes intermediate objects and overwrites non-object nodes', () => {
    const draft = { existing: 'scalar' }

    setNestedDraftValue(draft, 'name.value', 'Pastel')
    setNestedDraftValue(draft, 'existing.nested', 42)

    assert.deepEqual(draft, {
        existing: { nested: 42 },
        name: { value: 'Pastel' },
    })
})

test('readInputValue handles checkbox, multi-select, and scalar inputs', () => {
    assert.equal(readInputValue({ type: 'checkbox', checked: true, value: 'on' }), true)
    assert.equal(readInputValue({ type: 'checkbox', checked: false, value: 'on' }), false)
    assert.deepEqual(readInputValue({ type: 'select-multiple', multiple: true, selectedValues: ['1', '2'] }), ['1', '2'])
    assert.equal(readInputValue({ type: 'text', value: 'abc' }), 'abc')
})
