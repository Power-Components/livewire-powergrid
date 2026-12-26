import test from 'node:test'
import assert from 'node:assert/strict'

let component

globalThis.window = { pgAlpine: { data: (name, factory) => { component = factory() } } }
globalThis.CSS = { escape: (id) => id }

await import('../../resources/js/components/pgVirtualScroll/index.js')

const PADDING = 24

// Lays the columns out like a browser: as wide as the content, within the min-width and max-width of the sheet.
function tableWith(...contents) {
    const limit = (property, index) => component.sheet.css
        .match(new RegExp(`th:nth-child\\(${index + 1}\\)[^{]*{[^}]*${property}:([\\d.]+)px`))?.[1]

    const cells = contents.map((content, index) => ({
        dataset: { column: `column-${index}` },
        getBoundingClientRect: () => ({
            width: Math.min(Math.max(content + PADDING, limit('min-width', index) ?? 0), limit('max-width', index) ?? Infinity),
        }),
    }))

    return { id: 'grid', tHead: { rows: [{ cells }], getBoundingClientRect: () => ({ height: 40 }) } }
}

function render(...contents) {
    const table = tableWith(...contents)

    component.measure(table, [{ getBoundingClientRect: () => ({ height: 41 }) }])

    return table.tHead.rows[0].cells.map((cell) => cell.getBoundingClientRect().width)
}

test('the columns grow when the scroll brings wider content, and never shrink', () => {
    component.sheet = { css: '', replaceSync(css) { this.css = css } }

    assert.deepEqual(render(10, 200), [34, 224])
    assert.deepEqual(render(50, 200), [74, 224], 'ids of six digits after ids of one')
    assert.deepEqual(render(10, 90), [74, 224], 'narrower content keeps the columns in place')
    assert.deepEqual(render(60, 300), [84, 324])
})
