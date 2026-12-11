// resizableColumns(): drag the edge of a header cell to set the column width.
// The widths live in data-pg-widths on the <style> next to the table; the rules written here
// match ColumnResize::columnWidthsCss(), so a server render and a drag give the same layout.
// Handlers run from inside the header cells (their own x-data), so elements are found from the handle.
const cssString = value => `"${String(value).replace(/[\\"]/g, '\\$&').replace(/</g, '\\3c ').replace(/\n/g, '\\a ')}"`

function columnWidthsCss(tableId, widths) {
    const table = `table[id=${cssString(tableId)}]`
    let css = `${table}>thead>tr>th [data-value]{min-width:0;overflow:hidden;text-overflow:ellipsis}`

    Object.entries(widths).forEach(([column, width]) => {
        const cell = `[data-column=${cssString(column)}]`
        css += `${table}>thead>tr>${cell},${table}>tbody>tr>${cell}`
            + `{box-sizing:border-box;width:${width}px;min-width:${width}px;max-width:${width}px;overflow:hidden;text-overflow:ellipsis}`
            + `${table}>tbody>tr>${cell} div{overflow:hidden;text-overflow:ellipsis}`
    })

    return css
}

const parts = handle => {
    const wrapper = handle.closest('[data-pg-resize]')

    return {
        wrapper,
        th: handle.closest('th'),
        style: wrapper.querySelector(':scope > style[data-pg-widths]'),
        line: wrapper.querySelector(':scope > [data-pg-resize-line]'),
    }
}

const widthsOf = style => JSON.parse(style.dataset.pgWidths || '{}')

const clamp = (style, width) => Math.round(Math.min(Number(style.dataset.pgMax), Math.max(Number(style.dataset.pgMin), width)))

const isRtl = element => getComputedStyle(element).direction === 'rtl'

window.pgAlpine.data('pgColumnResize', () => ({
    drag: null,
    saveTimer: null,

    // width null restores the natural width
    setWidth(handle, width) {
        const { th, style } = parts(handle)
        const widths = widthsOf(style)

        width === null ? delete widths[th.dataset.column] : widths[th.dataset.column] = width

        style.dataset.pgWidths = JSON.stringify(widths)
        style.textContent = columnWidthsCss(style.dataset.pgTable, widths)
        width === null ? handle.removeAttribute('aria-valuenow') : handle.setAttribute('aria-valuenow', width)
    },

    save(handle, width) {
        clearTimeout(this.saveTimer)
        this.$wire.resizeColumn(handle.dataset.field, width)
    },

    resizeTo(handle, width) {
        const value = width === null ? null : clamp(parts(handle).style, width)

        this.setWidth(handle, value)
        this.save(handle, value)
    },

    resizeStart(event) {
        if (event.button !== 0) {
            return
        }

        event.preventDefault()

        const handle = event.currentTarget
        const { th, style } = parts(handle)

        const drag = {
            handle,
            startX: event.clientX,
            startWidth: th.getBoundingClientRect().width,
            before: widthsOf(style)[th.dataset.column] ?? null,
            moved: false,
        }

        const move = event => {
            const delta = (event.clientX - drag.startX) * (isRtl(th) ? -1 : 1)

            if (!drag.moved && Math.abs(delta) < 3) {
                return
            }

            drag.moved = true
            this.setWidth(handle, clamp(style, drag.startWidth + delta))
            this.showLine(handle)
        }

        const end = event => {
            handle.removeEventListener('pointermove', move)
            handle.removeEventListener('pointerup', end)
            handle.removeEventListener('pointercancel', end)
            window.removeEventListener('keydown', cancel, true)
            handle.hasPointerCapture(drag.pointerId) && handle.releasePointerCapture(drag.pointerId)
            parts(handle).line.style.display = 'none'

            if (drag.moved && event.type === 'pointerup') {
                this.save(handle, widthsOf(style)[th.dataset.column] ?? null)
            }
        }

        // Escape puts the width back as it was before the drag.
        const cancel = event => {
            if (event.key !== 'Escape') {
                return
            }

            event.preventDefault()
            event.stopPropagation()
            drag.moved && this.setWidth(handle, drag.before)
            end({ type: 'cancel' })
        }

        drag.pointerId = event.pointerId
        handle.setPointerCapture(event.pointerId)
        handle.addEventListener('pointermove', move)
        handle.addEventListener('pointerup', end)
        handle.addEventListener('pointercancel', end)
        window.addEventListener('keydown', cancel, true)
        this.showLine(handle)
    },

    // ←/→ resize, Shift for bigger steps, Enter restores the natural width (window-splitter pattern).
    resizeKey(event) {
        const handle = event.currentTarget

        if (event.key === 'Enter') {
            event.preventDefault()
            this.resizeTo(handle, null)

            return
        }

        const sign = { ArrowRight: 1, ArrowLeft: -1 }[event.key]

        if (!sign) {
            return
        }

        event.preventDefault()

        const { th, style } = parts(handle)
        const width = clamp(style, th.getBoundingClientRect().width + sign * (isRtl(th) ? -1 : 1) * (event.shiftKey ? 50 : 10))

        this.setWidth(handle, width)

        // One request once the keys stop.
        clearTimeout(this.saveTimer)
        this.saveTimer = setTimeout(() => this.save(handle, width), 400)
    },

    showLine(handle) {
        const { wrapper, th, line } = parts(handle)
        const rect = th.getBoundingClientRect()

        line.style.left = `${(isRtl(th) ? rect.left : rect.right) - wrapper.getBoundingClientRect().left}px`
        line.style.display = ''
    },
}))
