// Comparison list shared by every "Compare" button, the floating compare bar and the header badge.
// The server keeps the list in the session; each change is a fetch that returns the full list.
// The forms also work without JavaScript (the server then redirects back with a flash message).
export default function registerCompareStore(Alpine) {
    const state = window.compareState ?? { items: [], max: 3, flash: null, messages: {}, urls: {}, reloadOnChange: false };

    Alpine.store('compare', {
        items: state.items,
        max: state.max,
        messages: state.messages,
        message: null,
        replaceUrl: null,
        busy: false,
        timer: null,

        // "Add a product" picker: products of the listed category, searched as the customer types.
        picker: { open: false, query: '', items: [], category: null, loading: false, failed: false, seq: 0 },

        init() {
            if (state.flash) this.flash(state.flash.text, state.flash.ok);
        },

        has(id) {
            return this.items.some(item => item.id === id);
        },

        async send(url, method, extra = {}) {
            if (this.busy) return null;
            this.busy = true;
            const body = new FormData();
            body.append('_token', document.querySelector('meta[name="csrf-token"]').content);
            if (method !== 'POST') body.append('_method', method);
            Object.entries(extra).forEach(([key, value]) => body.append(key, value));

            let data = null;
            try {
                const response = await fetch(url, {
                    method: 'POST',
                    headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                    body,
                });
                data = await response.json();
            } catch (e) {
                data = null;
            }
            this.busy = false;

            if (! data || ! Array.isArray(data.items)) {
                this.flash(this.messages.error, false);
                return null;
            }
            this.items = data.items;
            this.replaceUrl = data.result === 'other_category' ? url : null;
            this.flash(data.message, data.ok);
            return data;
        },

        // A compare button's form: data-id, data-add (POST url) and data-remove (DELETE url).
        toggle(form) {
            const id = Number(form.dataset.id);
            return this.has(id) ? this.send(form.dataset.remove, 'DELETE') : this.send(form.dataset.add, 'POST');
        },

        // Start a new list with the product that was refused for being in another category.
        replace() {
            return this.replaceUrl ? this.send(this.replaceUrl, 'POST', { replace: 1 }) : null;
        },

        remove(item) {
            return this.send(item.remove_url, 'DELETE');
        },

        clear(url) {
            return this.send(url, 'DELETE');
        },

        openPicker() {
            Object.assign(this.picker, { open: true, query: '', items: [], failed: false });
            this.search();
        },

        closePicker() {
            this.picker.open = false;
        },

        async search() {
            const seq = ++this.picker.seq;
            this.picker.loading = true;
            this.picker.failed = false;
            let data = null;
            try {
                const url = new URL(state.urls.suggestions, window.location.origin);
                if (this.picker.query.trim() !== '') url.searchParams.set('q', this.picker.query.trim());
                const response = await fetch(url, { headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' } });
                data = response.ok ? await response.json() : null;
            } catch (e) {
                data = null;
            }
            if (seq !== this.picker.seq) return; // a newer search has started
            this.picker.loading = false;
            this.picker.failed = ! data;
            this.picker.items = data?.items ?? [];
            this.picker.category = data?.category ?? null;
        },

        async pick(item) {
            const data = await this.send(item.add_url, 'POST');
            if (! data?.ok) return;
            // The compare page's table is rendered by the server: reload it to show the new column.
            if (state.reloadOnChange) {
                window.location.reload();
                return;
            }
            this.picker.items = this.picker.items.filter(i => i.id !== item.id);
            if (this.items.length >= this.max) this.closePicker();
            else this.search(); // the list may now be limited to the category of the product just added
        },

        flash(text, ok = true) {
            clearTimeout(this.timer);
            this.message = { text, ok };
            this.timer = setTimeout(() => this.dismiss(), ok ? 3500 : 7000);
        },

        dismiss() {
            this.message = null;
            this.replaceUrl = null;
        },
    });
}
