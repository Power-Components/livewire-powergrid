{{-- Themed replacement for the browser dialog of wire:confirm (Button::confirm / confirmPrompt) inside this table. --}}
<dialog
    data-pg-confirm
    wire:ignore
    aria-labelledby="pg-confirm-message-{{ $tableName }}"
    class="{{ theme('table.confirm_dialog.dialog') }}"
>
    <form method="dialog">
        <div class="{{ theme('table.confirm_dialog.body') }}">
            <p
                id="pg-confirm-message-{{ $tableName }}"
                data-pg-confirm-message
                class="{{ theme('table.confirm_dialog.message') }}"
            ></p>
            <input
                data-pg-confirm-input
                aria-labelledby="pg-confirm-message-{{ $tableName }}"
                type="text"
                autocomplete="off"
                hidden
                class="{{ theme('table.confirm_dialog.input') }}"
            >
        </div>
        {{-- Confirm first: Enter submits with the first button (and does nothing while it is disabled). --}}
        <div class="{{ theme('table.confirm_dialog.actions') }}">
            <button
                type="submit"
                value="confirm"
                data-pg-confirm-accept
                data-class="{{ theme('table.confirm_dialog.confirm') }}"
                data-danger-class="{{ theme('table.confirm_dialog.confirm_danger') }}"
                class="{{ theme('table.confirm_dialog.confirm') }}"
            >@lang('livewire-powergrid::datatable.buttons_macros.confirm.confirm')</button>
            <button
                type="submit"
                value="cancel"
                data-pg-confirm-cancel
                class="{{ theme('table.confirm_dialog.cancel') }}"
            >@lang('livewire-powergrid::datatable.buttons_macros.confirm.cancel')</button>
        </div>
    </form>
</dialog>
