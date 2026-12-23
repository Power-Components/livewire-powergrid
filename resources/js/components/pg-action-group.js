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

    toggle() {
        this.open ? this.close() : this.show()
    },

    show() {
        // Fixed, not absolute: the table container scrolls horizontally and would clip the menu.
        const trigger = this.$refs.trigger.getBoundingClientRect()
        // clientWidth, not innerWidth: a fixed element's right edge does not include the scrollbar.
        const right = document.documentElement.clientWidth - trigger.right

        this.position = `position:fixed;top:${trigger.bottom + 4}px;right:${right}px`
        this.open = true

        this.$nextTick(() => {
            const height = this.$refs.panel.offsetHeight

            if (trigger.bottom + 4 + height > window.innerHeight) {
                this.position = `position:fixed;top:${Math.max(4, trigger.top - 4 - height)}px;right:${right}px`
            }
        })
    },

    close() {
        this.open = false
    },
}))
