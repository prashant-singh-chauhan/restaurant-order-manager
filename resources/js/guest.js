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

    async init() {
        await Promise.all([this.loadMenu(), this.loadSession()]);
        this.loading = false;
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
