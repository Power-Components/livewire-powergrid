window.pgAlpine.data('pgActionGroup', () => ({
    open: false,
    position: '',
    closeOnScroll: null,

    init() {
        // The menu is fixed to the viewport, so it would drift away from its row on scroll.
        this.closeOnScroll = () => this.close()
        window.addEventListener('scroll', this.closeOnScroll, true)
        window.addEventListener('resize', this.closeOnScroll)
    },

    destroy() {
        window.removeEventListener('scroll', this.closeOnScroll, true)
        window.removeEventListener('resize', this.closeOnScroll)
    },

    toggle(event = null) {
        this.open ? this.close() : this.show(event?.detail === 0 ? 'first' : null)
    },

    show(focus = null) {
        // Fixed, not absolute: the table container scrolls horizontally and would clip the menu.
        const trigger = this.$refs.trigger.getBoundingClientRect()
        // clientWidth, not innerWidth: a fixed element's right edge does not include the scrollbar.
        const right = document.documentElement.clientWidth - trigger.right

        this.position = `position:fixed;top:${trigger.bottom + 4}px;right:${right}px`
        this.open = true

        this.$nextTick(() => {
            const height = this.$refs.panel.offsetHeight
            const top = trigger.bottom + 4 + height > window.innerHeight
                ? Math.max(4, trigger.top - 4 - height)
                : trigger.bottom + 4
            const side = trigger.right - this.$refs.panel.offsetWidth < 4
                ? `left:${Math.max(4, trigger.left)}px`
                : `right:${right}px`

            this.position = `position:fixed;top:${top}px;${side}`

            const items = this.items()

            if (focus === 'first') items[0]?.focus()
            if (focus === 'last') items[items.length - 1]?.focus()
        })
    },

    close(returnFocus = false) {
        if (!this.open) return

        this.open = false

        if (returnFocus) this.$refs.trigger.focus()
    },

    items() {
        return [...this.$refs.panel.children]
            .map((wrapper) => wrapper.firstElementChild)
            .filter((item) => item && !item.disabled)
    },

    move(event) {
        const items = this.items()
        const index = items.indexOf(document.activeElement)
        const target = { ArrowDown: index + 1, ArrowUp: index - 1, Home: 0, End: items.length - 1 }[event.key]

        if (target === undefined || items.length === 0) return

        event.preventDefault()
        items[(target + items.length) % items.length].focus()
    },

    leave(event) {
        if (event.relatedTarget && !this.$root.contains(event.relatedTarget)) this.close()
    },
}))
