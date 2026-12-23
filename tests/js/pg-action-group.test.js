import test from 'node:test'
import assert from 'node:assert/strict'

let factory

globalThis.window = {
    pgAlpine: { data: (name, callback) => { factory = callback } },
    innerHeight: 800,
    addEventListener: () => {},
    removeEventListener: () => {},
}

globalThis.document = {
    activeElement: null,
    documentElement: { clientWidth: 1000 },
}

await import('../../resources/js/components/pg-action-group.js')

function focusable(name) {
    return {
        name,
        disabled: false,
        focus() {
            document.activeElement = this
        },
    }
}

function menu(rect = { top: 100, bottom: 130, left: 860, right: 900 }) {
    const trigger = focusable('trigger')
    trigger.getBoundingClientRect = () => rect

    const items = [focusable('duplicate'), focusable('archive'), focusable('delete')]
    const outside = focusable('outside')

    const group = factory()
    group.$refs = {
        trigger,
        panel: { offsetHeight: 90, offsetWidth: 160, children: items.map((item) => ({ firstElementChild: item })) },
    }
    group.$root = { contains: (element) => element === trigger || items.includes(element) }
    group.$nextTick = (callback) => callback()

    document.activeElement = trigger

    return { group, trigger, items, outside }
}

function key(name) {
    return { key: name, defaultPrevented: false, preventDefault() { this.defaultPrevented = true } }
}

test('opening from the keyboard focuses the first item, a mouse click leaves the focus alone', () => {
    const keyboard = menu()
    keyboard.group.toggle({ detail: 0 })

    assert.equal(keyboard.group.open, true)
    assert.equal(document.activeElement, keyboard.items[0])

    const mouse = menu()
    mouse.group.toggle({ detail: 1 })

    assert.equal(mouse.group.open, true)
    assert.equal(document.activeElement, mouse.trigger)
})

test('ArrowUp on the trigger opens the menu on the last item', () => {
    const { group, items } = menu()

    group.show('last')

    assert.equal(document.activeElement, items[2])
})

test('arrow keys, Home and End move between items and wrap around', () => {
    const { group, items } = menu()
    group.show('first')

    group.move(key('ArrowDown'))
    assert.equal(document.activeElement, items[1])

    group.move(key('End'))
    assert.equal(document.activeElement, items[2])

    group.move(key('ArrowDown'))
    assert.equal(document.activeElement, items[0])

    group.move(key('ArrowUp'))
    assert.equal(document.activeElement, items[2])

    group.move(key('Home'))
    assert.equal(document.activeElement, items[0])

    const other = key('a')
    group.move(other)
    assert.equal(other.defaultPrevented, false)
})

test('Escape closes the menu and gives the focus back to the trigger', () => {
    const { group, trigger, items } = menu()
    group.show()
    items[1].focus()

    group.close(true)

    assert.equal(group.open, false)
    assert.equal(document.activeElement, trigger)
})

test('the menu closes when the focus leaves the group, not when it moves inside', () => {
    const { group, items, outside } = menu()
    group.show('first')

    group.leave({ relatedTarget: items[1] })
    assert.equal(group.open, true)

    group.leave({ relatedTarget: null })
    assert.equal(group.open, true)

    group.leave({ relatedTarget: outside })
    assert.equal(group.open, false)
})

test('the menu lines up with the right edge of the trigger, or its left edge when it would leave the screen', () => {
    const atTheEnd = menu()
    atTheEnd.group.show()

    assert.equal(atTheEnd.group.position, 'position:fixed;top:134px;right:100px')

    const atTheStart = menu({ top: 100, bottom: 130, left: 16, right: 140 })
    atTheStart.group.show()

    assert.equal(atTheStart.group.position, 'position:fixed;top:134px;left:16px')

    const nearTheBottom = menu({ top: 750, bottom: 780, left: 860, right: 900 })
    nearTheBottom.group.show()

    assert.equal(nearTheBottom.group.position, 'position:fixed;top:656px;right:100px')
})
