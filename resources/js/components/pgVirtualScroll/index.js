import { isCovered, pickWindow, rowAt, spacerRowHeight, topOf } from './window.js'

// PowerGrid::virtualScroll(): asks the server for the rows around the scroll position (showRows) and keeps the
// spacer rows above and below them as tall as the records they stand in for.
window.pgAlpine.data('pgVirtualScroll', () => ({
    view: null,
    columns: null,
    needed: [],
    widths: [],
    requested: null,
    busy: false,
    hadFocus: false,
    atEnd: false,
    direction: 0,
    lastTop: 0,

    init() {
        // Not a <style> in the table: a morph would take it for the table's own content.
        this.sheet = new CSSStyleSheet()
        document.adoptedStyleSheets = [...document.adoptedStyleSheets, this.sheet]

        this.onScroll = () => {
            this.direction = Math.sign(this.$el.scrollTop - this.lastTop) || this.direction
            this.lastTop = this.$el.scrollTop
            this.atEnd = this.$el.scrollTop + this.$el.clientHeight >= this.$el.scrollHeight - 1
            this.update()
        }
        this.$el.addEventListener('scroll', this.onScroll, { passive: true })

        // Runs right after a morph and before the browser paints it.
        this.mutationObserver = new MutationObserver(() => this.refresh())
        this.mutationObserver.observe(this.$el, {
            childList: true,
            subtree: true,
            attributes: true,
            attributeFilter: ['data-pg-offset', 'data-pg-total', 'data-pg-query'],
        })

        // The first call comes with observe(): it measures the first render.
        this.resizeObserver = new ResizeObserver(() => {
            this.columns = null
            this.refresh()
        })
        this.resizeObserver.observe(this.$el)
    },

    destroy() {
        this.$el.removeEventListener('scroll', this.onScroll)
        this.mutationObserver.disconnect()
        this.resizeObserver.disconnect()
        document.adoptedStyleSheets = document.adoptedStyleSheets.filter((sheet) => sheet !== this.sheet)
    },

    table() {
        return this.$el.querySelector('table')
    },

    refresh() {
        const table = this.table()
        const body = table?.querySelector('tbody[data-pg-total]')

        // Still loading (deferLoading).
        if (!body) {
            this.view = null

            return
        }

        const previous = this.view
        const row = previous && rowAt(this.top(), previous)
        const rows = body.querySelectorAll('tr[data-pg-row-id]')
        const rowHeight = this.measure(table, rows) ?? previous?.rowHeight ?? 41
        const total = Number(body.dataset.pgTotal)

        this.view = {
            offset: Number(body.dataset.pgOffset),
            count: rows.length,
            total,
            max: Number(body.dataset.pgMax) || Infinity,
            rowHeight,
            spacer: spacerRowHeight(rowHeight, total, window.devicePixelRatio),
            query: body.dataset.pgQuery,
        }

        this.$el.style.setProperty('--pg-spacer-row', `${this.view.spacer}px`)
        table.setAttribute('aria-rowcount', total + 1)

        if (!this.busy) this.requested = null

        if (previous && previous.query !== this.view.query) {
            this.$el.scrollTop = 0
        } else if (previous && Math.abs(topOf(row, this.view) - this.top()) > 1) {
            // Compressed spacers or a new row height moved the rows: keep the same one at the top, or the end in view.
            this.$el.scrollTop = this.atEnd ? this.$el.scrollHeight : this.$el.scrollTop + topOf(row, this.view) - this.top()
        }

        this.lastTop = this.$el.scrollTop

        // The focused row was scrolled out of the rendered ones: keep the keyboard on the table.
        if (this.hadFocus && document.activeElement === document.body) this.$el.focus({ preventScroll: true })

        this.update()
    },

    // Fixes the column widths, which would follow the content of each window: they only grow, for wider content.
    // Returns the height of a row, if known.
    measure(table, rows) {
        const cells = [...table.tHead.rows[0].cells]
        const columns = cells.map((cell) => cell.dataset.column ?? '').join()
        const widths = () => cells.map((cell) => cell.getBoundingClientRect().width)
        const fits = () => widths().every((width, index) => width <= this.widths[index] + 0.5)

        if (!rows.length || (columns === this.columns && fits())) return this.view?.rowHeight

        // :where() lets the widths of resizableColumns() win.
        const id = `#${CSS.escape(table.id)}`
        // No max-width: it would cut wider content of a later window and hide from fits() that the column has to grow.
        const rules = (values) => values.map((value, index) => value > 0
            ? `:where(${id})>thead>tr>th:nth-child(${index + 1}),`
                + `:where(${id})>tbody>tr[data-pg-row-id]>td:nth-child(${index + 1})`
                + `{min-width:${value}px}`
            : '').join('')

        // What the content needs, then the same widths stretched to the whole table.
        this.sheet.replaceSync(`${id}{width:auto!important;min-width:0!important}`)
        const needed = columns === this.columns ? this.needed : []
        this.needed = widths().map((width, index) => Math.max(width, needed[index] ?? 0))
        this.sheet.replaceSync(rules(this.needed))
        this.widths = widths()
        this.columns = columns

        const rowHeight = Math.max(...[...rows].map((row) => row.getBoundingClientRect().height))

        this.sheet.replaceSync(
            `${id}{--pg-row-height:${rowHeight}px;--pg-head-height:${table.tHead.getBoundingClientRect().height}px}`
            + rules(this.widths),
        )

        return rowHeight
    },

    // How far the first record is above the bottom edge of the sticky header.
    top() {
        const table = this.table()
        const spacer = table.querySelector('tr[data-pg-spacer="above"]')

        return spacer
            ? this.$el.getBoundingClientRect().top + this.$el.clientTop + table.tHead.offsetHeight - spacer.getBoundingClientRect().top
            : 0
    },

    async update() {
        if (this.busy || !this.view?.total) return

        const { total, max, rowHeight } = this.view
        const screen = Math.ceil((this.$el.clientHeight - this.table().tHead.offsetHeight) / rowHeight) + 1
        const first = Math.min(Math.max(0, Math.floor(rowAt(this.top(), this.view))), Math.max(0, total - screen))
        const last = Math.min(total, first + screen)

        if (isCovered(first, last, this.view, this.direction)) return

        const { page, size } = pickWindow(first, last, total, this.direction, max)

        // Already answered: with a very low max_per_page even the best page misses rows, and asking again changes nothing.
        if (this.requested === `${page}:${size}`) return

        this.requested = `${page}:${size}`
        this.busy = true
        this.hadFocus = this.table().tBodies[0].contains(document.activeElement)

        try {
            await this.$wire.showRows(page, size)
        } catch {
            this.requested = null

            return
        } finally {
            this.busy = false
            this.hadFocus = false
        }

        this.update()
    },
}))
