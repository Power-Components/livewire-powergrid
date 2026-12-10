if (!window.pgInlinePopoverRegistered) {
    const register = () => {
        window.Alpine.data('pgInlinePopover', () => ({
            table: null,
            anchor: null,
            params: {},
            editor: 'text',
            draft: null,
            error: null,
            saving: false,
            mode: null, // 'edit' (popover editor) | 'error' (message for a checkbox, toggle or dropdown)
            pos: { left: 0, top: 0, width: null },
            picker: null,
            reposition: null,

            init() {
                this.table = this.$el.dataset.table;
            },

            owns(el) {
                return el instanceof HTMLElement && el.dataset.pgTable === this.table;
            },

            focusTarget(el) {
                this.close();
                this.anchor = el;
                this.params = JSON.parse(el.dataset.pgEdit || '{}');
                this.editor = this.params.editor || 'text';
                this.anchor.setAttribute('data-pg-editing', '');

                this.reposition = () => this.place();
                window.addEventListener('scroll', this.reposition, true);
                window.addEventListener('resize', this.reposition);
            },

            open(el) {
                if (!this.owns(el)) {
                    return;
                }

                if (this.anchor === el && this.mode === 'edit') {
                    return;
                }

                this.focusTarget(el);

                const value = this.params.value;

                this.draft = this.editor === 'multiselect'
                    ? (Array.isArray(value) ? value : []).map(String)
                    : (value ?? '');

                this.mode = 'edit';
                this.place();

                this.$nextTick(() => {
                    this.mountField();
                    this.place();
                });
            },

            // Checkbox, toggle and dropdown cells save at once; the popover only shows up for an error.
            commit(el, value) {
                if (!this.owns(el)) {
                    return;
                }

                this.focusTarget(el);
                this.send(value);
            },

            inline() {
                return ['text', 'number'].includes(this.editor) || (this.isDate() && !window.flatpickr);
            },

            isDate() {
                return ['date', 'datetime', 'time'].includes(this.editor);
            },

            calendar() {
                return this.isDate() && Boolean(window.flatpickr);
            },

            inputType() {
                return { number: 'number', date: 'date', datetime: 'datetime-local', time: 'time' }[this.editor] || 'text';
            },

            mountField() {
                if (this.calendar() && this.$refs.calendar) {
                    this.picker = window.flatpickr(this.$refs.calendar, {
                        inline: true,
                        appendTo: this.$refs.calendar,
                        defaultDate: this.draft || null,
                        enableTime: this.editor !== 'date',
                        noCalendar: this.editor === 'time',
                        time_24hr: true,
                        dateFormat: { date: 'Y-m-d', datetime: 'Y-m-d H:i', time: 'H:i' }[this.editor],
                        onChange: (dates, dateStr) => (this.draft = dateStr),
                    });

                    return;
                }

                if (this.editor === 'datetime' && typeof this.draft === 'string') {
                    this.draft = this.draft.replace(' ', 'T');
                }

                const field = this.$refs.field;

                if (field) {
                    field.focus();
                    field.select?.();
                }
            },

            today() {
                this.picker?.setDate(new Date(), true);
            },

            clear() {
                this.picker?.clear();
                this.draft = '';
            },

            // Opens below the cell, or above it when there is no room, and stays inside the viewport.
            place() {
                if (!this.anchor || !this.anchor.isConnected) {
                    return;
                }

                const anchor = this.anchor.getBoundingClientRect();
                const popover = this.$root.querySelector('[data-pg-popover]');
                const minimum = this.mode === 'error' ? 0 : (['textarea', 'multiselect'].includes(this.editor) ? 256 : 208);
                const width = this.calendar() && this.mode === 'edit' ? null : Math.max(anchor.width + 12, minimum);
                const height = popover ? popover.offsetHeight : 0;
                const realWidth = width ?? (popover ? popover.offsetWidth : 0);
                const below = anchor.bottom + 4;
                const fitsBelow = below + height <= window.innerHeight - 8 || anchor.top - height - 4 < 8;

                this.pos = {
                    width,
                    left: Math.max(8, Math.min(anchor.left - 6, window.innerWidth - realWidth - 8)),
                    top: fitsBelow ? below : anchor.top - height - 4,
                };
            },

            popoverStyle() {
                const width = this.pos.width ? `width: ${this.pos.width}px;` : (this.mode === 'error' ? 'max-width: 18rem;' : '');

                return `left: ${this.pos.left}px; top: ${this.pos.top}px; ${width}`;
            },

            payload(value) {
                if (this.editor === 'datetime' && typeof value === 'string') {
                    return value.replace('T', ' ').slice(0, 16);
                }

                if (this.editor === 'dropdown' || this.isDate()) {
                    return value === '' ? null : value;
                }

                return value;
            },

            save() {
                this.send(this.draft);
            },

            async send(value) {
                if (this.saving || !this.anchor) {
                    return;
                }

                const anchor = this.anchor;

                this.saving = true;
                this.error = null;

                try {
                    // The server answers with this cell (or every cell of the row) as partials with the same names.
                    const cell = anchor.closest('td');
                    const cells = this.params.refreshRow ? cell?.parentElement?.querySelectorAll(':scope > td[data-column]') ?? [] : [cell];

                    cells.forEach((td) => td?.setAttribute('wire:partial', `pg-cell-${this.table}-${this.params.id}-${td.dataset.column}`));

                    const result = await this.$wire.inlineEdit(this.params.field, this.params.id, this.payload(value));

                    if (result && result.ok) {
                        this.close();

                        return;
                    }

                    this.error = (result && result.error) || this.$root.dataset.failed || 'Error';

                    if (this.mode !== 'edit') {
                        this.revert(anchor);
                        this.mode = 'error';
                    }

                    this.$nextTick(() => this.place());
                } catch (e) {
                    // A server error (not a validation one): say so instead of leaving the editor stuck.
                    this.error = this.$root.dataset.failed || 'Error';

                    if (this.mode !== 'edit') {
                        this.revert(anchor);
                        this.mode = 'error';
                    }
                } finally {
                    this.saving = false;
                }
            },

            revert(el) {
                if (el.type === 'checkbox') {
                    el.checked = Boolean(this.params.value);
                } else if (el.tagName === 'SELECT') {
                    el.value = this.params.value === null || this.params.value === undefined ? '' : String(this.params.value);
                }
            },

            close() {
                this.picker?.destroy();
                this.picker = null;
                this.anchor?.removeAttribute('data-pg-editing');
                this.anchor = null;
                this.mode = null;
                this.error = null;
                window.removeEventListener('scroll', this.reposition, true);
                window.removeEventListener('resize', this.reposition);
            },

            cancel() {
                const anchor = this.anchor;

                this.close();

                if (anchor && anchor.tagName === 'BUTTON' && anchor.isConnected) {
                    anchor.focus();
                }
            },
        }));
    };

    if (window.Alpine) {
        register();
    } else {
        document.addEventListener('alpine:init', () => {
            register();
        });
    }
    window.pgInlinePopoverRegistered = true;
}
