@props(['tableName' => ''])

@php
    $iconButton = theme('inline_edit.icon', 'grid size-6 place-items-center rounded-md text-zinc-400 hover:bg-zinc-100 hover:text-zinc-700 dark:hover:bg-zinc-700 dark:hover:text-zinc-200');
    $confirmButton = theme('inline_edit.confirm', 'grid size-6 place-items-center rounded-md text-accent hover:bg-accent-50 disabled:opacity-50 dark:hover:bg-accent-500/10');
    $errorIcon = theme('inline_edit.error_icon', 'grid size-6 place-items-center rounded-md text-red-500');
    $field = theme('inline_edit.field', 'block w-full min-w-0 bg-transparent px-2.5 py-1.5 text-sm text-zinc-800 outline-none dark:text-zinc-100');
@endphp

{{-- The single inline editor of this table; editable cells open it with a pg-inline-edit / pg-inline-commit event. --}}
<div
    wire:ignore
    x-data="pgInlinePopover"
    data-table="{{ $tableName }}"
    data-failed="{{ __('This value could not be saved.') }}"
    x-on:pg-inline-edit.window="open($event.detail)"
    x-on:pg-inline-commit.window="commit($event.detail.el, $event.detail.value)"
>
    <template x-if="mode">
        <form
            data-pg-popover
            novalidate
            :style="popoverStyle()"
            class="{{ theme('inline_edit.popover', 'fixed z-50 overflow-hidden rounded-lg border border-zinc-200 bg-white shadow-lg ring-accent focus-within:ring-2 dark:border-zinc-700 dark:bg-zinc-800') }}"
            x-on:submit.prevent="save()"
            x-on:keydown.escape.prevent.stop="cancel()"
            x-on:click.outside="cancel()"
        >
            <template x-if="mode === 'edit' && inline()">
                <div class="relative">
                    <input
                        x-ref="field"
                        :type="inputType()"
                        :step="editor === 'number' ? 'any' : null"
                        x-model="draft"
                        :aria-label="params.title"
                        :aria-invalid="error ? 'true' : 'false'"
                        class="{{ $field }} pe-16"
                    >
                    <div class="absolute inset-y-0 end-1 flex items-center gap-0.5">
                        <button type="button" x-on:click="cancel()" class="{{ $iconButton }}" aria-label="{{ __('Cancel') }}">
                            <svg class="size-3.5" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path d="M6.28 5.22a.75.75 0 0 0-1.06 1.06L8.94 10l-3.72 3.72a.75.75 0 1 0 1.06 1.06L10 11.06l3.72 3.72a.75.75 0 1 0 1.06-1.06L11.06 10l3.72-3.72a.75.75 0 0 0-1.06-1.06L10 8.94 6.28 5.22Z"/></svg>
                        </button>
                        <button type="submit" :disabled="saving" :class="error ? @js($errorIcon) : @js($confirmButton)" aria-label="{{ __('Save') }}">
                            <svg x-show="! error" class="size-4" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M16.704 4.153a.75.75 0 0 1 .143 1.052l-8 10.5a.75.75 0 0 1-1.127.075l-4.5-4.5a.75.75 0 0 1 1.06-1.06l3.894 3.893 7.48-9.817a.75.75 0 0 1 1.05-.143Z" clip-rule="evenodd"/></svg>
                            <svg x-show="error" class="size-4" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M18 10a8 8 0 1 1-16 0 8 8 0 0 1 16 0Zm-8-5a.75.75 0 0 1 .75.75v4.5a.75.75 0 0 1-1.5 0v-4.5A.75.75 0 0 1 10 5Zm0 10a1 1 0 1 0 0-2 1 1 0 0 0 0 2Z" clip-rule="evenodd"/></svg>
                        </button>
                    </div>
                </div>
            </template>

            <template x-if="mode === 'edit' && editor === 'textarea'">
                <textarea x-ref="field" x-model="draft" rows="3" :aria-label="params.title" class="{{ $field }} resize-y"></textarea>
            </template>

            <template x-if="mode === 'edit' && editor === 'multiselect'">
                <select x-ref="field" multiple x-model="draft" :aria-label="params.title" class="{{ $field }} min-h-24">
                    <template x-for="option in params.options || []" :key="String(option.value)">
                        <option :value="String(option.value)" :selected="draft.includes(String(option.value))" x-text="option.label"></option>
                    </template>
                </select>
            </template>

            <template x-if="mode === 'edit' && calendar()">
                <div x-ref="calendar" class="pg-inline-calendar"></div>
            </template>

            <template x-if="mode === 'edit' && ! inline()">
                <div class="{{ theme('inline_edit.footer', 'flex items-center justify-end gap-0.5 border-t border-zinc-100 px-1 py-1 dark:border-zinc-700') }}">
                    <template x-if="calendar()">
                        <div class="me-auto flex items-center gap-1">
                            <button type="button" x-on:click="today()" class="{{ theme('inline_edit.chip', 'rounded-md border border-zinc-200 px-2 py-0.5 text-xs text-zinc-600 hover:bg-zinc-100 dark:border-zinc-700 dark:text-zinc-300 dark:hover:bg-zinc-700') }}">{{ __('Today') }}</button>
                            <button type="button" x-on:click="clear()" class="{{ theme('inline_edit.chip', 'rounded-md border border-zinc-200 px-2 py-0.5 text-xs text-zinc-600 hover:bg-zinc-100 dark:border-zinc-700 dark:text-zinc-300 dark:hover:bg-zinc-700') }}">{{ __('Clear') }}</button>
                        </div>
                    </template>
                    <button type="button" x-on:click="cancel()" class="{{ $iconButton }}" aria-label="{{ __('Cancel') }}">
                        <svg class="size-3.5" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path d="M6.28 5.22a.75.75 0 0 0-1.06 1.06L8.94 10l-3.72 3.72a.75.75 0 1 0 1.06 1.06L10 11.06l3.72 3.72a.75.75 0 1 0 1.06-1.06L11.06 10l3.72-3.72a.75.75 0 0 0-1.06-1.06L10 8.94 6.28 5.22Z"/></svg>
                    </button>
                    <button type="submit" :disabled="saving" :class="error ? @js($errorIcon) : @js($confirmButton)" aria-label="{{ __('Save') }}">
                        <svg class="size-4" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M16.704 4.153a.75.75 0 0 1 .143 1.052l-8 10.5a.75.75 0 0 1-1.127.075l-4.5-4.5a.75.75 0 0 1 1.06-1.06l3.894 3.893 7.48-9.817a.75.75 0 0 1 1.05-.143Z" clip-rule="evenodd"/></svg>
                    </button>
                </div>
            </template>

            <div x-show="error" class="flex items-start gap-1">
                <p x-text="error" role="alert" class="{{ theme('inline_edit.message', 'flex-1 px-2.5 pb-2 pt-1 text-xs text-red-600 dark:text-red-400') }}"></p>
                <button x-show="mode === 'error'" type="button" x-on:click="cancel()" class="{{ $iconButton }} m-0.5" aria-label="{{ __('Cancel') }}">
                    <svg class="size-3.5" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path d="M6.28 5.22a.75.75 0 0 0-1.06 1.06L8.94 10l-3.72 3.72a.75.75 0 1 0 1.06 1.06L10 11.06l3.72 3.72a.75.75 0 1 0 1.06-1.06L11.06 10l3.72-3.72a.75.75 0 0 0-1.06-1.06L10 8.94 6.28 5.22Z"/></svg>
                </button>
            </div>
        </form>
    </template>
</div>
