export const IGNORED_DRAFT_INPUT_TYPES = ['button', 'submit', 'reset', 'file', 'image']

/**
 * Normalize the draft container so it is always a plain object.
 *
 * @param {unknown} raw
 * @returns {Record<string, unknown>}
 */
export function normalizeDraftContainer(raw) {
    if (raw === null || raw === undefined || Array.isArray(raw) || typeof raw !== 'object') {
        return {}
    }

    return raw
}

/**
 * Count unique active filter fields from enabled filter pills,
 * excluding filterBuilder entries and collapsing `_start`/`_end` bounds.
 *
 * @param {Array<Record<string, unknown>>} filters
 * @returns {number}
 */
export function countActiveFilterPills(filters) {
    const unique = new Set()

    ;(filters || []).forEach((filter) => {
        if ((filter?.source || null) === 'filterBuilder') {
            return
        }

        let field = String(filter?.field || '')
        field = field.replace(/_start$/, '').replace(/_end$/, '')

        if (field !== '') {
            unique.add(field)
        }
    })

    return unique.size
}

/**
 * Compute viewport-clamped dropdown panel geometry.
 *
 * @param {{
 *   triggerRect: { top: number, bottom: number, right: number },
 *   panelHeight: number,
 *   columns: number|string|undefined,
 *   viewportWidth: number,
 *   viewportHeight: number,
 *   margin?: number,
 *   gap?: number,
 * }} params
 * @returns {{ sheet: true } | { sheet: false, width: number, left: number, top: number, maxHeight: number }}
 */
export function computePanelGeometry({
    triggerRect,
    panelHeight,
    columns,
    viewportWidth,
    viewportHeight,
    margin = 8,
    gap = 8,
}) {
    if (viewportWidth < 768) {
        return { sheet: true }
    }

    const widths = { 1: 320, 2: 512, 3: 672 }
    const width = Math.min(widths[columns] ?? 672, viewportWidth - margin * 2)

    let left = triggerRect.right - width
    left = Math.max(margin, Math.min(left, viewportWidth - width - margin))

    const below = viewportHeight - triggerRect.bottom - gap - margin
    const above = triggerRect.top - gap - margin
    const flip = below < panelHeight && above > below

    const top = flip ? Math.max(margin, triggerRect.top - gap - panelHeight) : triggerRect.bottom + gap
    const maxHeight = Math.max(160, flip ? above : below)

    return { sheet: false, width, left, top, maxHeight }
}

/**
 * @param {string} name
 * @returns {boolean}
 */
export function isModelAttributeName(name) {
    return name === 'wire:model'
        || name.startsWith('wire:model.')
        || name === 'x-model'
        || name.startsWith('x-model.')
}

/**
 * Resolve the draft path from an explicit `data-pg-draft` marker or model attributes.
 *
 * @param {string|null|undefined} markedPath
 * @param {Array<{ name: string, value: string }>} attributes
 * @returns {string|null}
 */
export function extractDraftPath(markedPath, attributes = []) {
    if (markedPath) {
        return markedPath
    }

    let property = null

    for (const attr of attributes) {
        if (!isModelAttributeName(attr.name)) {
            continue
        }

        if (attr.value && attr.value.indexOf('draftFilters') === 0) {
            property = attr.value
            break
        }
    }

    if (!property || property.indexOf('draftFilters') !== 0) {
        return null
    }

    const path = property.replace(/^draftFilters\.?/, '')

    return path === '' ? null : path
}

/**
 * Set a dot-separated path on a target object, creating nested objects as needed.
 *
 * @param {Record<string, unknown>} obj
 * @param {string} path
 * @param {unknown} value
 */
export function setNestedDraftValue(obj, path, value) {
    const parts = path.split('.')
    let current = obj

    for (let i = 0; i < parts.length - 1; i++) {
        const key = parts[i]

        if (typeof current[key] !== 'object' || current[key] === null || Array.isArray(current[key])) {
            current[key] = {}
        }

        current = current[key]
    }

    current[parts[parts.length - 1]] = value
}

/**
 * Extract the normalized scalar or array value from an input descriptor.
 *
 * @param {{ type?: string, checked?: boolean, multiple?: boolean, selectedValues?: string[], value?: unknown }} descriptor
 * @returns {unknown}
 */
export function readInputValue(descriptor) {
    if (descriptor.type === 'checkbox') {
        return Boolean(descriptor.checked)
    }

    if (descriptor.multiple) {
        return descriptor.selectedValues ?? []
    }

    return descriptor.value
}
