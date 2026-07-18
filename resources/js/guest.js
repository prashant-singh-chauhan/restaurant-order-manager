import Alpine from 'alpinejs';

/**
 * The guest ordering PWA. A thin Alpine client over the tested guest API
 * (Slice 2): it fetches the menu + session, builds a client-side cart, and
 * places order rounds. All prices shown are advisory — the server re-prices
 * every round authoritatively.
 */
Alpine.data('guestMenu', () => ({
    loading: true,
    placing: false,
    menu: null,
    session: null,
    activeCategory: null,
    search: '',
    vegOnly: false,
    cart: [],
    // item sheet
    sheetItem: null,
    sheetVariantId: null,
    sheetAddonIds: [],
    sheetQty: 1,
    sheetNotes: '',
    showCart: false,
    showService: false,
    serviceToast: '',
    // billing / pay
    billing: false,
    paying: false,
    payError: '',
    paid: false,
    splitWays: 1,
    // assistant / upsell
    showAssistant: false,
    assistantQ: '',
    assistantThread: [],
    assistantBusy: false,
    upsell: [],

    async init() {
        await Promise.all([this.loadMenu(), this.loadSession()]);
        this.loading = false;
    },

    get billRequested() {
        return this.session?.status === 'bill_requested';
    },

    get grandTotal() {
        return this.session?.totals?.total ?? '0.00';
    },

    /** Your share when splitting the bill N ways (remainder on the first payer). */
    get splitShare() {
        const total = Math.round(parseFloat(this.grandTotal) * 100);
        const ways = Math.max(1, this.splitWays);
        const base = Math.floor(total / ways);
        const remainder = total - base * ways;
        return ((base + remainder) / 100).toFixed(2);
    },

    async loadMenu() {
        const res = await fetch('/api/guest/menu', {
            headers: { Accept: 'application/json' },
            credentials: 'same-origin',
        });
        this.menu = await res.json();
        this.activeCategory = this.menu.categories?.[0]?.uuid ?? null;
    },

    async loadSession() {
        const res = await fetch('/api/guest/session', {
            headers: { Accept: 'application/json' },
            credentials: 'same-origin',
        });
        this.session = (await res.json()).data;
    },

    get categories() {
        return this.menu?.categories ?? [];
    },

    get visibleItems() {
        const category = this.categories.find((c) => c.uuid === this.activeCategory);
        let items = category?.items ?? [];
        if (this.vegOnly) {
            items = items.filter((i) => i.veg);
        }
        const query = this.search.trim().toLowerCase();
        if (query) {
            items = items.filter((i) => (i.name || '').toLowerCase().includes(query));
        }
        return items;
    },

    get cartCount() {
        return this.cart.reduce((n, line) => n + line.qty, 0);
    },

    get cartTotal() {
        return this.cart.reduce((total, line) => total + this.linePrice(line), 0).toFixed(2);
    },

    get sheetPrice() {
        if (! this.sheetItem) {
            return '0.00';
        }

        return this.linePrice({
            item: this.sheetItem,
            variantId: this.sheetVariantId,
            addonIds: this.sheetAddonIds,
            qty: this.sheetQty,
        }).toFixed(2);
    },

    linePrice(line) {
        const variant = line.item.variants.find((v) => v.id === line.variantId);
        const base = parseFloat(variant ? variant.price : line.item.price);
        const addons = (line.addonIds || []).reduce((sum, id) => {
            const addon = line.item.addons.find((a) => a.id === id);
            return sum + (addon ? parseFloat(addon.price) : 0);
        }, 0);
        return (base + addons) * line.qty;
    },

    /** Total for a placed (server-side) tab line: (unit + add-ons) × qty. */
    roundLineTotal(line) {
        const addons = (line.addons || []).reduce(
            (sum, addon) => sum + parseFloat(addon.price) * (addon.qty || 1),
            0,
        );
        return (parseFloat(line.unit_price) + addons) * line.qty;
    },

    lineVariantName(line) {
        return line.item.variants.find((v) => v.id === line.variantId)?.name ?? null;
    },

    lineAddonNames(line) {
        return (line.addonIds || [])
            .map((id) => line.item.addons.find((a) => a.id === id)?.name)
            .filter(Boolean);
    },

    /** Descriptive one-line summary of a cart line's options. */
    lineOptions(line) {
        return [this.lineVariantName(line), ...this.lineAddonNames(line)].filter(Boolean).join(' · ');
    },

    incLine(index) {
        this.cart[index].qty += 1;
    },

    decLine(index) {
        if (this.cart[index].qty > 1) {
            this.cart[index].qty -= 1;
        } else {
            this.removeLine(index);
        }
    },

    sameAddons(a, b) {
        if (a.length !== b.length) {
            return false;
        }
        const x = [...a].sort();
        const y = [...b].sort();

        return x.every((value, index) => value === y[index]);
    },

    /** Two cart lines merge only if item, variant, add-ons AND notes all match. */
    sameLine(a, b) {
        return a.item.uuid === b.item.uuid
            && a.variantId === b.variantId
            && (a.notes || '') === (b.notes || '')
            && this.sameAddons(a.addonIds, b.addonIds);
    },

    /** Stack quantity onto an identical line; otherwise add a new row. */
    addLine(line) {
        const existing = this.cart.find((l) => this.sameLine(l, line));
        if (existing) {
            existing.qty += line.qty;

            return;
        }
        this.cart.push(line);
    },

    openSheet(item) {
        this.sheetItem = item;
        this.sheetVariantId = item.variants?.[0]?.id ?? null;
        this.sheetAddonIds = [];
        this.sheetQty = 1;
        this.sheetNotes = '';
    },

    closeSheet() {
        this.sheetItem = null;
    },

    addToCart() {
        this.addLine({
            item: this.sheetItem,
            variantId: this.sheetVariantId,
            addonIds: [...this.sheetAddonIds],
            qty: this.sheetQty,
            notes: this.sheetNotes,
        });
        this.closeSheet();
    },

    removeLine(index) {
        this.cart.splice(index, 1);
    },

    async requestService(type) {
        try {
            const res = await fetch('/api/guest/service', {
                method: 'POST',
                headers: {
                    Accept: 'application/json',
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                },
                credentials: 'same-origin',
                body: JSON.stringify({ type }),
            });

            if (res.ok) {
                this.showService = false;
                this.serviceToast = 'Staff have been notified';
                setTimeout(() => (this.serviceToast = ''), 2500);
            }
        } catch (e) {
            // ignore — the throttle or a dropped request; the guest can retry
        }
    },

    /** Ask the grounded menu assistant a question. */
    async askAssistant() {
        const question = this.assistantQ.trim();
        if (!question || this.assistantBusy) {
            return;
        }
        this.assistantThread.push({ role: 'you', text: question });
        this.assistantQ = '';
        this.assistantBusy = true;
        try {
            const res = await fetch('/api/guest/assistant', {
                method: 'POST',
                headers: {
                    Accept: 'application/json',
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                },
                credentials: 'same-origin',
                body: JSON.stringify({ question }),
            });
            const data = await res.json();
            this.assistantThread.push({ role: 'assistant', text: data.answer || '…' });
        } catch (e) {
            this.assistantThread.push({ role: 'assistant', text: 'Sorry, I could not answer that just now.' });
        } finally {
            this.assistantBusy = false;
        }
    },

    /** Fetch "goes well with" suggestions for the current cart. */
    async loadUpsell() {
        if (!this.cart.length) {
            this.upsell = [];
            return;
        }
        try {
            const res = await fetch('/api/guest/upsell', {
                method: 'POST',
                headers: {
                    Accept: 'application/json',
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                },
                credentials: 'same-origin',
                body: JSON.stringify({ item_uuids: [...new Set(this.cart.map((l) => l.item.uuid))] }),
            });
            this.upsell = (await res.json()).suggestions ?? [];
        } catch (e) {
            this.upsell = [];
        }
    },

    /** Add an upsell suggestion straight to the cart by its menu item. */
    addSuggestion(suggestion) {
        const item = this.findItem(suggestion.uuid);
        if (item) {
            this.addLine({ item, variantId: item.variants?.[0]?.id ?? null, addonIds: [], qty: 1, notes: '' });
            this.upsell = this.upsell.filter((s) => s.uuid !== suggestion.uuid);
        }
    },

    findItem(uuid) {
        for (const category of this.categories) {
            const match = category.items.find((i) => i.uuid === uuid);
            if (match) {
                return match;
            }
        }
        return null;
    },

    /** Ask for the bill — freezes the tab and rings reception. */
    async requestBill() {
        if (this.billing) {
            return;
        }
        this.billing = true;
        try {
            const res = await fetch('/api/guest/bill', {
                method: 'POST',
                headers: {
                    Accept: 'application/json',
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                },
                credentials: 'same-origin',
            });
            if (res.ok) {
                await this.loadSession();
                this.serviceToast = 'Bill requested — staff are on it';
                setTimeout(() => (this.serviceToast = ''), 2500);
            }
        } finally {
            this.billing = false;
        }
    },

    /**
     * Pay the whole tab online. Opens Razorpay checkout against the pre-created
     * order; the server settles authoritatively on the webhook, so we poll the
     * session for the "paid" truth rather than trusting the client callback.
     */
    async payOnline() {
        if (this.paying) {
            return;
        }
        this.paying = true;
        this.payError = '';
        try {
            const res = await fetch('/api/guest/payment/intent', {
                method: 'POST',
                headers: {
                    Accept: 'application/json',
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                },
                credentials: 'same-origin',
            });
            if (! res.ok) {
                throw new Error('intent');
            }
            const intent = await res.json();
            await this.openCheckout(intent);
        } catch (e) {
            this.payError = 'Could not start payment. Please try again or pay at the counter.';
            this.paying = false;
        }
    },

    openCheckout(intent) {
        return new Promise((resolve) => {
            const launch = () => {
                const rzp = new window.Razorpay({
                    key: intent.key,
                    order_id: intent.order_id,
                    amount: Math.round(parseFloat(intent.amount) * 100),
                    currency: 'INR',
                    name: intent.restaurant,
                    theme: { color: '#e0a83e' },
                    handler: () => this.awaitPaid(),
                    modal: { ondismiss: () => { this.paying = false; resolve(); } },
                });
                rzp.on('payment.failed', () => {
                    this.payError = 'Payment failed. Please try again.';
                    this.paying = false;
                });
                rzp.open();
                resolve();
            };

            if (window.Razorpay) {
                launch();
            } else {
                const script = document.createElement('script');
                script.src = 'https://checkout.razorpay.com/v1/checkout.js';
                script.onload = launch;
                script.onerror = () => {
                    this.payError = 'Could not load the payment window.';
                    this.paying = false;
                    resolve();
                };
                document.head.appendChild(script);
            }
        });
    },

    /** Poll the session until the webhook has settled it as paid. */
    async awaitPaid() {
        for (let i = 0; i < 20; i++) {
            await new Promise((r) => setTimeout(r, 1500));
            await this.loadSession();
            if (this.session?.status === 'closed') {
                this.paid = true;
                this.paying = false;
                return;
            }
        }
        this.paying = false;
    },

    async placeOrder() {
        if (! this.cart.length || this.placing) {
            return;
        }
        this.placing = true;

        const payload = {
            items: this.cart.map((line) => ({
                item_uuid: line.item.uuid,
                qty: line.qty,
                variant_id: line.variantId,
                addon_ids: line.addonIds,
                notes: line.notes || null,
            })),
        };

        try {
            const res = await fetch('/api/guest/session/rounds', {
                method: 'POST',
                headers: {
                    Accept: 'application/json',
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                    'Idempotency-Key': crypto.randomUUID(),
                },
                credentials: 'same-origin',
                body: JSON.stringify(payload),
            });

            if (res.ok) {
                this.cart = [];
                this.showCart = false;
                await this.loadSession();
            }
        } finally {
            this.placing = false;
        }
    },
}));

window.Alpine = Alpine;
Alpine.start();
