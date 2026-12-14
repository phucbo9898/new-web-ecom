// Cart badge and "added to cart" toast. The server keeps the cart; adding is a fetch that returns
// the new item count. The add-to-cart form also works without JavaScript (redirect + flash message).
export default function registerCartStore(Alpine) {
    const state = window.cartState ?? { count: 0, flash: null, messages: {} };

    Alpine.store('cart', {
        count: state.count,
        messages: state.messages,
        message: null,
        busy: false,
        timer: null,

        init() {
            if (state.flash) this.flash(state.flash.text, state.flash.level);
        },

        // Post an add-to-cart form (fields variant_id, quantity) and update the badge.
        async add(form) {
            if (this.busy) return null;
            this.busy = true;
            let data = null;
            try {
                const response = await fetch(form.action, {
                    method: 'POST',
                    headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                    body: new FormData(form),
                });
                data = await response.json();
            } catch (e) {
                data = null;
            }
            this.busy = false;

            if (! data || typeof data.message !== 'string') {
                this.flash(this.messages.error, 'error');
                return null;
            }
            if (typeof data.count === 'number') this.count = data.count;
            this.flash(data.message, data.level ?? (data.ok === false ? 'error' : 'warning'));
            return data;
        },

        flash(text, level = 'success') {
            clearTimeout(this.timer);
            this.message = { text, level };
            this.timer = setTimeout(() => this.dismiss(), level === 'success' ? 4000 : 7000);
        },

        dismiss() {
            this.message = null;
        },
    });
}
