// PowerGrid::virtualScroll(): which rows to render for a scroll position.
// The rendered rows ("view") are an ordinary page: { offset, count, total, rowHeight, spacer }.

const MIN_ROWS = 60
// In screens. Four rendered screens always leave this much above and below the visible one (see the test).
const RENDERED = 4
const ROOM = 1.4
// Rows ahead of the scroll are worth this many rows behind it.
const AHEAD = 4
// Browsers stop growing an element at about 33 million physical pixels.
const MAX_HEIGHT = 15_000_000
const MAX_PHYSICAL_HEIGHT = 30_000_000

const even = (number) => Math.ceil(number / 2) * 2

/**
 * The page that holds rows [first, last) with the most room, mostly ahead of the scroll (direction 1 down, -1 up).
 * Never longer than max (max_per_page): the server would shorten it and answer with other rows.
 */
export function pickWindow(first, last, total, direction = 0, max = Infinity) {
    const smallest = Math.min(even(Math.max(MIN_ROWS, (last - first) * RENDERED)), Math.max(1, Math.floor(max / 4)) * 2)
    let best = null

    for (let size = smallest; size < smallest * 2; size += 2) {
        const page = Math.floor(first / size) + 1
        const above = page === 1 ? Infinity : first - (page - 1) * size
        const below = page * size >= total ? Infinity : page * size - last
        const room = Math.min(direction > 0 ? above * AHEAD : above, direction < 0 ? below * AHEAD : below)

        if (!best || room > best.room) best = { page, size, room }
    }

    return best
}

/** Whether rows [first, last) are rendered with rows to spare where the scroll goes, or up to the end of the table. */
export function isCovered(first, last, { offset, count, total, max = Infinity }, direction = 0) {
    // With a low max_per_page there is less to spare, and none below four screens of rows.
    const spare = Math.max(0, max - (last - first) * RENDERED) * ROOM / RENDERED
    const room = Math.ceil(Math.min((last - first) * ROOM, spare))

    return (offset === 0 || first - (direction > 0 ? 0 : room) >= offset)
        && (offset + count >= total || last + (direction < 0 ? 0 : room) <= offset + count)
}

/** The height a row takes in the spacers: its own, until the table would outgrow what a browser can scroll. */
export function spacerRowHeight(rowHeight, total, pixelRatio) {
    return Math.min(rowHeight, Math.min(MAX_HEIGHT, MAX_PHYSICAL_HEIGHT / pixelRatio) / total)
}

/** The row at a distance from the top of the first record, with the scrolled part of it as a fraction. */
export function rowAt(top, { offset, count, rowHeight, spacer }) {
    const above = offset * spacer
    const rendered = count * rowHeight

    if (top < above) return top / spacer
    if (top <= above + rendered) return offset + (top - above) / rowHeight

    return offset + count + (top - above - rendered) / spacer
}

/** The opposite of rowAt(). */
export function topOf(row, { offset, count, rowHeight, spacer }) {
    if (row < offset) return row * spacer
    if (row <= offset + count) return offset * spacer + (row - offset) * rowHeight

    return offset * spacer + count * rowHeight + (row - offset - count) * spacer
}
