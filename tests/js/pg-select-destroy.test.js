import test from 'node:test'
import assert from 'node:assert/strict'

const components = {}
let cleared
let destroyed

globalThis.window = Object.assign(new EventTarget(), {
    pgAlpine: { data: (name, factory) => { components[name] = factory } },
    TomSelect: class {
        constructor(element, params) {
            element.tomselect = this
            params.onInitialize()
        }
        clear() { cleared++ }
        destroy() { destroyed++ }
    },
    SlimSelect: class {
        constructor({ select }) { select.slim = this }
        setSelected() { cleared++ }
        destroy() { destroyed++ }
    },
})

await import('../../resources/js/components/select/tomSelect.js')
await import('../../resources/js/components/select/slimSelect.js')

for (const name of ['pgTomSelect', 'pgSlimSelect']) {
    // A dependent filter replaces its widget each time its options change.
    test(`${name} is destroyed and stops listening when it leaves the page`, () => {
        cleared = destroyed = 0

        const select = Object.assign(components[name](), {
            $el: { dataset: { pgParams: JSON.stringify({ tableName: 'grid', dataField: 'city_id' }) } },
            $refs: { select_picker_city_id_grid: {} },
        })
        const clear = () => window.dispatchEvent(new Event('pg:clear_multi_select::grid:city_id'))

        select.init()
        clear()
        assert.equal(cleared, 1)

        select.destroy()
        clear()
        assert.equal(destroyed, 1)
        assert.equal(cleared, 1)
    })
}
