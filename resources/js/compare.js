// Comparison list shared by every "Compare" button, the floating compare bar and the header badge.
// The server keeps the list in the session; each change is a fetch that returns the full list.
// The forms also work without JavaScript (the server then redirects back with a flash message).
export default function registerCompareStore(Alpine) {
    const state = window.compareState ?? { items: [], max: 3, flash: null, messages: {} };

    Alpine.store('compare', {
        items: state.items,
        max: state.max,
        messages: state.messages,
        message: null,
        replaceUrl: null,
        busy: false,
        timer: null,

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
