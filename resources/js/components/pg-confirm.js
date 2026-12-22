// Inside a PowerGrid table, wire:confirm (Button::confirm / confirmPrompt) opens the table's themed <dialog>
// instead of the browser's confirm()/prompt(). Without this script, Livewire's native dialog still runs.
const CONFIRM = '[wire\\:confirm], [wire\\:confirm\\.prompt]'

const openConfirm = (dialog, el, action, instead) => {
    const isPrompt = el.hasAttribute('wire:confirm.prompt')
    const raw = (el.getAttribute(isPrompt ? 'wire:confirm.prompt' : 'wire:confirm') || '').replaceAll('\\n', '\n')
    const [question, expected] = isPrompt ? raw.split('|').map((part) => part.trim()) : [raw, null]

    const input = dialog.querySelector('[data-pg-confirm-input]')
    const accept = dialog.querySelector('[data-pg-confirm-accept]')

    dialog.querySelector('[data-pg-confirm-message]').textContent = question || 'Are you sure?'
    accept.className = el.hasAttribute('data-pg-confirm-danger') ? accept.dataset.dangerClass : accept.dataset.class
    input.hidden = !isPrompt
    input.value = ''
    accept.disabled = isPrompt

    input.oninput = () => {
        accept.disabled = input.value.trim() !== expected
    }

    // Escape, Cancel and Confirm all end in "close"; returnValue says which.
    dialog.returnValue = ''
    dialog.addEventListener('close', () => {
        dialog.returnValue === 'confirm' && (!isPrompt || input.value.trim() === expected) ? action() : instead()
    }, { once: true })

    dialog.showModal()
    ;(isPrompt ? input : accept).focus()
}

document.addEventListener('click', (event) => {
    const el = event.target instanceof Element ? event.target.closest(CONFIRM) : null
    const dialog = el?.closest('.pg-container')?.querySelector('dialog[data-pg-confirm]')

    if (!el || !dialog) return

    // Livewire calls this before running wire:click; capture phase runs first, so it sees ours.
    el.__livewire_confirm = (action, instead) => openConfirm(dialog, el, action, instead)
}, true)
