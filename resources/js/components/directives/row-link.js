// Rows with a rowUrl() navigate on click; interactive elements inside the row keep their own click.
const INTERACTIVE = 'a, button, input, select, textarea, label, summary, [role="button"], [contenteditable], [wire\\:click], [x-on\\:click], [\\@click], [data-pg-row-link-ignore]'

window.pgAlpine.directive('pg-row-link', (el) => {
    const open = (newTab) => {
        const url = new URL(el.dataset.pgRowUrl, window.location.href)

        // Row data can end up in the URL: never run javascript: or data: URLs.
        if (url.protocol !== 'http:' && url.protocol !== 'https:') return

        newTab ? window.open(url.href, '_blank', 'noopener') : window.location.assign(url.href)
    }

    const fromInteractive = (event) => {
        const target = event.target.closest(INTERACTIVE)

        return target !== null && target !== el && el.contains(target)
    }

    el.addEventListener('click', (event) => {
        if (event.defaultPrevented || fromInteractive(event) || window.getSelection()?.toString()) return

        open(event.metaKey || event.ctrlKey)
    })

    el.addEventListener('auxclick', (event) => {
        if (event.button === 1 && !fromInteractive(event)) open(true)
    })

    el.addEventListener('keydown', (event) => {
        if (event.key === 'Enter' && event.target === el) open(event.metaKey || event.ctrlKey)
    })
})
