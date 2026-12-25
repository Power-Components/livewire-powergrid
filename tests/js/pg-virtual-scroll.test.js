import test from 'node:test'
import assert from 'node:assert/strict'

import { isCovered, pickWindow, rowAt, spacerRowHeight, topOf } from '../../resources/js/components/pgVirtualScroll/window.js'

test('every position gets a window with rows to spare where the scroll goes', () => {
    for (const [visible, total, direction] of [[14, 500, 0], [14, 500_000, 0], [14, 500_000, 1], [14, 500_000, -1], [52, 500_000, 1], [120, 20_000, 0]]) {
        const step = total > 20_000 ? 7 : 1

        for (let first = 0; first <= total - visible; first += step) {
            const { page, size } = pickWindow(first, first + visible, total, direction)
            const view = { offset: (page - 1) * size, count: Math.min(size, total - (page - 1) * size), total }

            assert.equal(size % 2, 0, 'an odd size would swap the colours of zebra rows')
            assert.ok(isCovered(first, first + visible, view, direction), `rows ${first} to ${first + visible} of ${total}, direction ${direction}`)
        }
    }
})

test('with a low max_per_page every position still gets all its rows, in pages the server does not shorten', () => {
    for (const [visible, max] of [[12, 100], [20, 100], [20, 81], [52, 208], [130, 1000]]) {
        for (const direction of [0, 1, -1]) {
            for (let first = 0; first <= 100_000 - visible; first += 3) {
                const { page, size } = pickWindow(first, first + visible, 100_000, direction, max)
                const view = { offset: (page - 1) * size, count: size, total: 100_000, max }

                assert.ok(size <= max, `${size} rows with a limit of ${max}`)
                assert.ok(isCovered(first, first + visible, view, direction), `rows ${first} to ${first + visible}, limit ${max}, direction ${direction}`)
            }
        }
    }
})

test('a table shorter than a window needs a single page', () => {
    assert.deepEqual(pickWindow(0, 5, 5).page, 1)
    assert.ok(isCovered(0, 5, { offset: 0, count: 5, total: 5 }))
})

test('asks for more rows before the visible ones reach the edge', () => {
    const view = { offset: 100, count: 60, total: 1000 }

    assert.ok(isCovered(122, 136, view))
    assert.ok(!isCovered(110, 124, view))
    assert.ok(!isCovered(135, 149, view))
    assert.ok(isCovered(135, 149, view, -1), 'scrolling up, the rows below are behind')
})

test('rows keep their real height until the table outgrows the browser', () => {
    assert.equal(spacerRowHeight(40, 1_000, 1), 40)
    assert.ok(spacerRowHeight(40, 5_000_000, 1) * 5_000_000 <= 15_000_000)
    assert.ok(spacerRowHeight(40, 5_000_000, 3) * 5_000_000 <= 10_000_000)
})

test('position and row convert both ways, also when the spacers are compressed', () => {
    for (const spacer of [40, 3]) {
        const view = { offset: 1000, count: 60, total: 5000, rowHeight: 40, spacer }

        for (const row of [0, 10.5, 999, 1000, 1030.25, 1060, 1061, 4999]) {
            assert.ok(Math.abs(rowAt(topOf(row, view), view) - row) < 1e-6, `row ${row} with ${spacer}px spacers`)
        }
    }
})
