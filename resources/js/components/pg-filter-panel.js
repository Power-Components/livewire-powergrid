import {
    IGNORED_DRAFT_INPUT_TYPES,
    computePanelGeometry,
    countActiveFilterPills,
    extractDraftPath,
    normalizeDraftContainer,
    readInputValue,
    setNestedDraftValue,
} from './pg-filter-panel-state'

const PANEL_OVERLAYS = '.flatpickr-calendar, .ts-dropdown, .ss-content'
const OPEN_OVERLAYS = '.flatpickr-calendar.open, .ts-wrapper.dropdown-active, .ss-content.ss-open-below, .ss-content.ss-open-above'

window.pgAlpine.data('pgFilterPanel', () => ({
    open: false,
    pressedInside: false,
    loading: null,

    init() {
        this.ensureDraftObject()

        if (this.$el.dataset.openOnLoad === 'true') {
            this.open = true
        }

        // Smart positioning: keep the panel anchored to the trigger but always
        // inside the viewport (clamp + flip), so it never gets clipped off-screen.
        this.$watch('open', (open) => {
            if (open) {
                this.ensureDraftObject()
                this.$nextTick(() => this.positionPanel())

                return
            }

            this.$el.querySelectorAll('.flatpickr-input').forEach((input) => input._flatpickr?.close())
            this.releaseRoom()
        })

        // flatpickr positions its calendar right after onOpen, so measure on the next frame.
        this.$el.addEventListener('pg-overlay-open', (event) => {
            requestAnimationFrame(() => this.makeRoomFor(event.detail.overlay))
        })
        this.$el.addEventListener('pg-overlay-close', () => this.releaseRoom())

        this.reposition = () => {
            if (this.open) {
                this.positionPanel()
            }
        }

        // Decide "outside" on press, not on click: flatpickr opens on mousedown and its
        // portaled calendar can land under the cursor, retargeting the click to <body>.
        this.trackPress = (event) => {
            this.pressedInside = event.target instanceof Element
                && (this.$el.contains(event.target) || event.target.closest(PANEL_OVERLAYS) !== null)
        }

        window.addEventListener('resize', this.reposition)
        window.addEventListener('scroll', this.reposition, true)
        window.addEventListener('pointerdown', this.trackPress, true)
    },

    destroy() {
        window.removeEventListener('resize', this.reposition)
        window.removeEventListener('scroll', this.reposition, true)
        window.removeEventListener('pointerdown', this.trackPress, true)
    },

    positionPanel() {
        const trigger = this.$el.querySelector('[data-cy="filter-dropdown-trigger"]')
        const panel = this.$el.querySelector('[data-cy="filter-dropdown-panel"]')

        if (!trigger || !panel) {
            return
        }

        const geometry = computePanelGeometry({
            triggerRect: trigger.getBoundingClientRect(),
            panelHeight: panel.offsetHeight || 0,
            columns: panel.dataset.columns,
            viewportWidth: window.innerWidth,
            viewportHeight: window.innerHeight,
        })

        // Below the breakpoint the panel is a full-width sheet handled by CSS.
        if (geometry.sheet) {
            panel.style.position = panel.style.top = panel.style.left = ''
            panel.style.right = panel.style.width = panel.style.maxHeight = ''

            return
        }

        panel.style.position = 'fixed'
        panel.style.width = `${geometry.width}px`
        panel.style.left = `${geometry.left}px`
        panel.style.right = 'auto'
        panel.style.top = `${geometry.top}px`
        panel.style.bottom = 'auto'
        panel.style.maxHeight = `${geometry.maxHeight}px`
    },

    ensureDraftObject() {
        ensureDraftObject(this.$wire)
    },

    // Pad the body so the footer (Apply) sits below a portaled overlay instead of under it.
    makeRoomFor(overlay) {
        const body = this.$el.querySelector('[data-cy="filter-dropdown-body"]')
        const footer = this.$el.querySelector('[data-cy="filter-dropdown-footer"]')

        if (!this.open || !body || !footer || !overlay) {
            return
        }

        this.releaseRoom()

        // Discount the open animation's translateY (flatpickr's fpFadeInDown) to get the resting position.
        const transform = getComputedStyle(overlay).transform
        const shift = transform === 'none' ? 0 : new DOMMatrixReadOnly(transform).m42
        const overlap = overlay.getBoundingClientRect().bottom - shift - footer.getBoundingClientRect().top + 8

        if (overlap > 0) {
            body.style.paddingBottom = `${parseFloat(getComputedStyle(body).paddingBottom) + overlap}px`
        }
    },

    releaseRoom() {
        const body = this.$el.querySelector('[data-cy="filter-dropdown-body"]')

        if (body) {
            body.style.paddingBottom = ''
        }
    },

    // Fetch the lazy filter fields once; hover/focus on the trigger calls it ahead of the click.
    prefetch() {
        if (this.$wire.filterPanelLoaded) {
            return Promise.resolve()
        }

        this.loading ??= this.$wire.loadFilterPanel()
            .then(() => {
                this.ensureDraftObject()

                if (this.open) {
                    this.$nextTick(() => this.positionPanel())
                }
            })
            .finally(() => { this.loading = null })

        return this.loading
    },

    // Open at once; fields still loading show a placeholder until the request returns.
    async toggle() {
        this.open = !this.open

        if (this.open) {
            await this.prefetch()
        }
    },

    badgeCount() {
        return countActiveFilterPills(this.$wire.enabledFilters || [])
    },

    // Esc closes an open calendar/select first; runs in capture so it sees the overlay before the library closes it.
    closeOnEscape() {
        if (document.querySelector(OPEN_OVERLAYS)) {
            return
        }

        this.open = false
    },

    closeOnOutside(event) {
        const target = event.target

        if (!(target instanceof Element)) {
            this.open = false

            return
        }

        if (this.pressedInside || target.closest(PANEL_OVERLAYS)) {
            return
        }

        this.open = false
    },

    apply() {
        // No fields yet means an empty draft, which would wipe the active filters.
        if (!this.$wire.filterPanelLoaded) {
            return
        }

        const draft = collectDraftFrom(this.$root)
        this.open = false
        this.$wire.applyFilters(draft)
    },

    clearAll() {
        this.$wire.clearAllFilters()
    },
}))

window.pgAlpine.data('pgFilterFlyout', () => ({
    init() {
        ensureDraftObject(this.$wire)
    },

    apply() {
        const draft = collectDraftFrom(this.$root)
        this.$wire.showFilters = false
        this.$wire.applyFilters(draft)
    },
}))

function ensureDraftObject(wire) {
    const normalized = normalizeDraftContainer(wire.draftFilters)

    if (normalized !== wire.draftFilters) {
        wire.draftFilters = normalized
    }
}

function collectDraftFrom(root) {
    const draft = {}

    root.querySelectorAll('input, select, textarea').forEach((el) => {
        if (IGNORED_DRAFT_INPUT_TYPES.includes(el.type)) {
            return
        }

        const path = extractDraftPath(el.getAttribute('data-pg-draft'), el.attributes)

        if (!path) {
            return
        }

        const value = readInputValue({
            type: el.type,
            checked: el.checked,
            multiple: el.multiple,
            selectedValues: el.multiple ? Array.from(el.selectedOptions).map((option) => option.value) : undefined,
            value: el.value,
        })

        setNestedDraftValue(draft, path, value)
    })

    return draft
}
