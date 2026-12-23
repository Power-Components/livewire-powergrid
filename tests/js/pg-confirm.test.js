import test from 'node:test'
import assert from 'node:assert/strict'

let onClick

globalThis.Element = class {}
globalThis.document = {
    activeElement: null,
    addEventListener: (type, handler) => { onClick = handler },
}

await import('../../resources/js/components/pg-confirm.js')

function focusable(name, extra = {}) {
    return {
        name,
        focus() {
            document.activeElement = this
        },
        ...extra,
    }
}

function table() {
    const parts = {
        '[data-pg-confirm-message]': { textContent: '' },
        '[data-pg-confirm-input]': focusable('input', { hidden: true, value: '' }),
        '[data-pg-confirm-accept]': focusable('accept', { className: '', disabled: false, dataset: { class: 'plain', dangerClass: 'danger' } }),
        '[data-pg-confirm-cancel]': focusable('cancel'),
    }

    const listeners = []
    const dialog = {
        open: false,
        returnValue: '',
        querySelector: (selector) => parts[selector],
        addEventListener: (type, listener) => listeners.push(listener),
        showModal() {
            this.open = true
        },
        close(value) {
            this.open = false
            this.returnValue = value
            listeners.splice(0).forEach((listener) => listener())
        },
    }

    return { dialog, parts, container: { querySelector: () => dialog } }
}

function button(container, attributes, { visible = true, group = null } = {}) {
    const el = new Element()

    Object.assign(el, focusable('button'), {
        hasAttribute: (name) => name in attributes,
        getAttribute: (name) => attributes[name] ?? null,
        checkVisibility: () => visible,
        closest: (selector) => ({
            '.pg-container': container,
            '[x-data="pgActionGroup"]': group,
        })[selector] ?? el,
    })

    return el
}

function click(el) {
    const calls = []

    el.focus()
    onClick({ target: el })
    el.__livewire_confirm(() => calls.push('action'), () => calls.push('instead'))

    return calls
}

test('a danger confirm opens on Cancel, a plain one on Confirm', () => {
    const plain = table()
    click(button(plain.container, { 'wire:confirm': 'Archive?' }))

    assert.equal(document.activeElement, plain.parts['[data-pg-confirm-accept]'])
    assert.equal(plain.parts['[data-pg-confirm-accept]'].className, 'plain')

    const danger = table()
    click(button(danger.container, { 'wire:confirm': 'Delete?', 'data-pg-confirm-danger': 'true' }))

    assert.equal(document.activeElement, danger.parts['[data-pg-confirm-cancel]'])
    assert.equal(danger.parts['[data-pg-confirm-accept]'].className, 'danger')
})

test('a danger prompt still opens on its input', () => {
    const { parts, container } = table()

    click(button(container, { 'wire:confirm.prompt': 'Type it | WIPE', 'data-pg-confirm-danger': 'true' }))

    assert.equal(document.activeElement, parts['[data-pg-confirm-input]'])
    assert.equal(parts['[data-pg-confirm-input]'].hidden, false)
})

test('Cancel runs nothing and Confirm runs the action once', () => {
    const { dialog, container } = table()

    const cancelled = click(button(container, { 'wire:confirm': 'Archive?' }))
    dialog.close('cancel')

    const confirmed = click(button(container, { 'wire:confirm': 'Archive?' }))
    dialog.close('confirm')

    assert.deepEqual(cancelled, ['instead'])
    assert.deepEqual(confirmed, ['action'])
})

test('the focus goes back to the menu trigger when the button that opened the dialog is hidden', () => {
    const { dialog, container } = table()
    const trigger = focusable('trigger')
    const group = { querySelector: (selector) => (selector === '[x-ref="trigger"]' ? trigger : null) }

    click(button(container, { 'wire:confirm': 'Archive?' }, { visible: false, group }))
    document.activeElement = null
    dialog.close('cancel')

    assert.equal(document.activeElement, trigger)

    const visible = button(container, { 'wire:confirm': 'Archive?' }, { group })
    click(visible)
    document.activeElement = visible
    dialog.close('cancel')

    assert.equal(document.activeElement, visible)
})
