// Column::sticky(): measures the left sticky header cells and exposes each cumulative offset
// as --pg-sticky-{slot} on the table, so re-rendered rows pick it up without running JS.
// Header cells also get --pg-sticky-head-bg: the first opaque background above them, since
// themes often paint the thead and leave its row transparent.
window.pgAlpine.data('pgSticky', () => ({
    resizeObserver: null,
    mutationObserver: null,

    init() {
        this.resizeObserver = new ResizeObserver(() => this.measure())
        this.mutationObserver = new MutationObserver(() => this.observe())
        this.mutationObserver.observe(this.$el, { childList: true, subtree: true })
        this.observe()
    },

    headerCells() {
        return [...this.$el.querySelectorAll('thead [data-pg-sticky-slot]')]
            .sort((a, b) => a.dataset.pgStickySlot - b.dataset.pgStickySlot)
    },

    observe() {
        this.resizeObserver.disconnect()
        this.headerCells().forEach((cell) => this.resizeObserver.observe(cell))
        this.measure()
    },

    measure() {
        this.measureHeadBackground()

        let left = 0

        this.headerCells().forEach((cell) => {
            this.$el.style.setProperty(`--pg-sticky-${cell.dataset.pgStickySlot}`, `${left}px`)
            left += cell.getBoundingClientRect().width
        })
    },

    measureHeadBackground() {
        let element = this.$el.querySelector('thead [data-pg-sticky]')?.parentElement

        while (element && element !== this.$el.parentElement) {
            const color = getComputedStyle(element).backgroundColor

            if (color !== 'transparent' && !/^rgba\(.*,\s*0\)$|\/\s*0\)$/.test(color)) {
                this.$el.style.setProperty('--pg-sticky-head-bg', color)

                return
            }

            element = element.parentElement
        }
    },

    destroy() {
        this.resizeObserver?.disconnect()
        this.mutationObserver?.disconnect()
    },
}))
