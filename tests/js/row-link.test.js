import test, { beforeEach } from 'node:test'
import assert from 'node:assert/strict'

const opened = []
let directive

globalThis.window = {
    pgAlpine: { directive: (name, callback) => { directive = callback } },
    location: { href: 'https://app.test/people' },
    open: (...args) => opened.push(args),
    getSelection: () => null,
}

await import('../../resources/js/components/directives/row-link.js')

function row(url) {
    const el = new EventTarget()
    el.dataset = { pgRowUrl: url }
    el.closest = () => null
    el.contains = () => true

    return el
}

function link(el) {
    const cleanups = []

    directive(el, {}, { cleanup: (callback) => cleanups.push(callback) })

    return () => cleanups.forEach((callback) => callback())
}

function cmdClick(el) {
    const event = new Event('click', { cancelable: true })
    event.metaKey = true

    el.dispatchEvent(event)
}

beforeEach(() => {
    opened.length = 0
})

test('opens the row once when the directive runs again on the same row', () => {
    const el = row('/people/1')

    link(el)
    link(el)
    cmdClick(el)

    assert.deepEqual(opened, [['https://app.test/people/1', '_blank', 'noopener']])
})

test('stops opening the row once Alpine cleans the directive up', () => {
    const el = row('/people/1')
    const unlink = link(el)

    unlink()
    cmdClick(el)

    assert.equal(opened.length, 0)
})

test('ignores a click after the url left the row', () => {
    const el = row('/people/1')

    link(el)
    delete el.dataset.pgRowUrl
    cmdClick(el)

    assert.equal(opened.length, 0)
})

test('never opens a javascript: url', () => {
    const el = row('javascript:alert(1)')

    link(el)
    cmdClick(el)

    assert.equal(opened.length, 0)
})
