// Rows with a rowUrl() navigate on click; interactive elements inside the row keep their own click.
const INTERACTIVE = 'a, button, input, select, textarea, label, summary, [role="button"], [contenteditable], [wire\\:click], [x-on\\:click], [\\@click], [data-pg-row-link-ignore]'

window.pgAlpine.directive('pg-row-link', (el, directive, { cleanup }) => {
    // A Livewire morph can run the directive again on a row it keeps: one set of listeners per row.
    el._pgRowLinkCleanup?.()

    const open = (newTab) => {
        // The morph may have taken the link off the row since the listeners were added.
        if (!el.dataset.pgRowUrl) return

        let url

        try {
            url = new URL(el.dataset.pgRowUrl, window.location.href)
        } catch {
            return
        }

        // Row data can end up in the URL: never run javascript: or data: URLs.
        if (url.protocol !== 'http:' && url.protocol !== 'https:') return

        newTab ? window.open(url.href, '_blank', 'noopener') : window.location.assign(url.href)
    }

    const fromInteractive = (event) => {
        const target = event.target.closest(INTERACTIVE)

        return target !== null && target !== el && el.contains(target)
    }

    const onClick = (event) => {
        if (event.defaultPrevented || fromInteractive(event) || window.getSelection()?.toString()) return

        open(event.metaKey || event.ctrlKey)
    }

    const onAuxClick = (event) => {
        if (event.button === 1 && !fromInteractive(event)) open(true)
    }

    const onKeydown = (event) => {
        if (event.key === 'Enter' && event.target === el) open(event.metaKey || event.ctrlKey)
    }

    el.addEventListener('click', onClick)
    el.addEventListener('auxclick', onAuxClick)
    el.addEventListener('keydown', onKeydown)

    const remove = () => {
        el.removeEventListener('click', onClick)
        el.removeEventListener('auxclick', onAuxClick)
        el.removeEventListener('keydown', onKeydown)

        if (el._pgRowLinkCleanup === remove) delete el._pgRowLinkCleanup
    }

    el._pgRowLinkCleanup = remove

    // Alpine runs this when x-pg-row-link leaves the row (rowUrl() returned null) or the row goes away.
    cleanup(remove)
})
