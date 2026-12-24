import test from 'node:test'
import assert from 'node:assert/strict'

const hooks = {}
let onReady
let finished = 0

globalThis.window = Object.assign(new EventTarget(), {
    pgAlpine: { data: () => {} },
    Livewire: { hook: (name, callback) => { hooks[name] = callback } },
})
globalThis.Livewire = window.Livewire
globalThis.document = { addEventListener: (name, callback) => { onReady = callback } }

await import('../../resources/js/components/pgResponsive/index.js')
onReady()

window.addEventListener('pg-livewire-request-finished', () => finished++)

// The browser state has no setUp.responsive: the server strips everything but footer.perPage.
async function commit(isResponsive) {
    const component = {
        ephemeral: { setUp: { footer: { perPage: 10 } } },
        el: { querySelector: (selector) => isResponsive && selector === '[x-data="pgResponsive"]' ? {} : null },
    }

    finished = 0
    hooks.commit({ component, succeed: (callback) => callback(), fail: () => {} })
    await Promise.resolve()

    return finished
}

test('recalculates the hidden columns after a request of a responsive table', async () => {
    assert.equal(await commit(true), 1)
})

test('ignores requests of other components', async () => {
    assert.equal(await commit(false), 0)
})
