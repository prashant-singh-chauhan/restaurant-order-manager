<x-layouts.guest :title="$session->table->name">
    <div x-data="guestMenu" x-cloak class="min-h-screen bg-base-100 pb-32">
        {{-- Glass header --}}
        <header class="sticky top-0 z-30 border-b border-white/5 bg-base-100/70 backdrop-blur-xl">
            <div class="flex items-center justify-between gap-3 px-5 py-4">
                <div class="min-w-0">
                    <p class="text-[11px] font-medium uppercase tracking-[0.2em] text-primary/70">Now serving</p>
                    <h1 class="truncate font-display text-xl leading-tight">{{ $session->restaurant->name }}</h1>
                </div>
                <div class="flex shrink-0 items-center gap-2">
                    @if ($aiEnabled)
                        <button
                            type="button"
                            x-on:click="showAssistant = true"
                            class="rounded-2xl border border-white/10 bg-base-200/60 px-3 py-2 text-sm font-medium transition active:scale-95 hover:border-primary/40"
                            aria-label="Ask the menu assistant"
                        >✨ Ask</button>
                    @endif
                    <button
                        type="button"
                        x-on:click="showService = true"
                        class="rounded-2xl border border-white/10 bg-base-200/60 px-3 py-2 text-sm font-medium transition active:scale-95 hover:border-primary/40"
                        aria-label="Call for service"
                    >🔔 Service</button>
                    <div class="rounded-2xl border border-white/10 bg-base-200/60 px-3 py-1.5 text-right">
                        <div class="text-[10px] uppercase tracking-wider opacity-50">{{ $session->table->name }} · code</div>
                        <div class="font-mono text-sm tracking-[0.3em] text-primary">{{ $session->share_code }}</div>
                    </div>
                </div>
            </div>

            {{-- Category pills --}}
            <div x-show="!loading" class="flex gap-2 overflow-x-auto px-5 pb-3 [scrollbar-width:none] [&::-webkit-scrollbar]:hidden">
                <template x-for="cat in categories" :key="cat.uuid">
                    <button
                        type="button"
                        class="shrink-0 rounded-full px-4 py-1.5 text-sm font-medium transition active:scale-95 motion-safe:duration-200"
                        :class="activeCategory === cat.uuid ? 'bg-primary text-primary-content shadow-lg shadow-primary/25' : 'bg-base-200 text-base-content/60 hover:bg-base-300'"
                        x-on:click="activeCategory = cat.uuid"
                        x-text="cat.name"
                    ></button>
                </template>
            </div>
        </header>

        {{-- Search + veg filter --}}
        <div x-show="!loading" class="flex items-center gap-2 px-5 pt-4">
            <label class="relative flex-1">
                <svg class="pointer-events-none absolute left-3.5 top-1/2 size-4 -translate-y-1/2 opacity-40" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                    <circle cx="11" cy="11" r="7" /><path stroke-linecap="round" d="m20 20-3-3" />
                </svg>
                <input
                    type="search"
                    x-model="search"
                    placeholder="Search dishes"
                    class="w-full rounded-full border border-white/10 bg-base-200/60 py-2.5 pl-10 pr-4 text-sm outline-none transition focus:border-primary/50"
                >
            </label>
            <button
                type="button"
                x-on:click="vegOnly = !vegOnly"
                class="flex shrink-0 items-center gap-2 rounded-full border px-3.5 py-2.5 text-sm font-medium transition"
                :class="vegOnly ? 'border-success/50 bg-success/10 text-success' : 'border-white/10 bg-base-200/60 text-base-content/60'"
            >
                <span class="inline-flex size-3 items-center justify-center rounded-sm border border-current">
                    <span class="size-1.5 rounded-full bg-current"></span>
                </span>
                Veg
            </button>
        </div>

        {{-- Skeletons --}}
        <div x-show="loading" class="space-y-3 px-5 pt-6">
            <div class="skeleton h-24 w-full rounded-3xl"></div>
            <div class="skeleton h-24 w-full rounded-3xl"></div>
            <div class="skeleton h-24 w-full rounded-3xl"></div>
        </div>

        {{-- Items --}}
        <div x-show="!loading" class="space-y-3 px-5 pt-4">
            <template x-for="item in visibleItems" :key="item.uuid">
                <div
                    class="flex gap-4 rounded-3xl border border-white/5 bg-base-200/50 p-4 transition hover:border-white/10 motion-safe:duration-200"
                    :class="item.is_available ? '' : 'opacity-40'"
                >
                    {{-- Gradient tile with the dish initial --}}
                    <div class="relative grid size-16 shrink-0 place-items-center overflow-hidden rounded-2xl bg-linear-to-br from-primary/25 to-base-300 font-display text-2xl text-primary/80">
                        <span x-text="item.name.charAt(0)"></span>
                        <span class="absolute left-1 top-1 inline-flex size-3 items-center justify-center rounded-sm border bg-base-100/70" :class="item.veg ? 'border-success' : 'border-error'">
                            <span class="size-1.5 rounded-full" :class="item.veg ? 'bg-success' : 'bg-error'"></span>
                        </span>
                    </div>

                    <div class="flex min-w-0 flex-1 flex-col">
                        <div class="flex items-start justify-between gap-2">
                            <h3 class="font-medium leading-tight" x-text="item.name"></h3>
                            <span x-show="item.calories" class="tooltip tooltip-left shrink-0 rounded-full bg-base-300/70 px-2 py-0.5 text-[11px] opacity-70" data-tip="AI-estimated · approximate values" x-text="item.calories + ' kcal'"></span>
                        </div>
                        <p x-show="item.description" class="mt-0.5 line-clamp-2 text-sm text-base-content/50" x-text="item.description"></p>

                        <div x-show="item.rating_count > 0" class="mt-1 flex items-center gap-1 text-xs">
                            <span class="text-primary">★</span>
                            <span class="font-medium" x-text="Number(item.rating_avg).toFixed(1)"></span>
                            <span class="opacity-40" x-text="'· ' + item.rating_count"></span>
                        </div>

                        <div class="mt-auto flex items-center justify-between pt-2">
                            <span class="font-semibold text-primary" x-text="'₹' + item.price"></span>

                            <template x-if="item.is_available">
                                <button
                                    type="button"
                                    x-on:click="openSheet(item)"
                                    class="rounded-full bg-primary/15 px-4 py-1.5 text-sm font-semibold text-primary transition hover:bg-primary hover:text-primary-content active:scale-95 motion-safe:duration-150"
                                >Add</button>
                            </template>
                            <span x-show="!item.is_available" class="rounded-full bg-error/15 px-3 py-1 text-xs font-medium text-error">Sold out</span>
                        </div>
                    </div>
                </div>
            </template>

            <p x-show="!visibleItems.length" class="py-12 text-center text-sm opacity-50">No dishes match your filters.</p>
        </div>

        {{-- Running tab --}}
        <template x-if="session && session.rounds && session.rounds.length">
            <div class="mx-5 mt-6 rounded-3xl border border-white/5 bg-base-200/40 p-5">
                <div class="mb-4 flex items-center justify-between">
                    <h2 class="font-display text-lg">Your tab</h2>
                    <span class="rounded-full bg-base-300/70 px-3 py-1 text-xs opacity-70" x-text="session.rounds.length + (session.rounds.length === 1 ? ' round' : ' rounds')"></span>
                </div>

                <div class="space-y-3">
                    <template x-for="round in session.rounds" :key="round.uuid">
                        <div class="rounded-2xl bg-base-300/25 p-3">
                            <div class="mb-2 flex items-center justify-between">
                                <span class="text-[11px] font-medium uppercase tracking-wider text-primary/60" x-text="'Round ' + round.round_no"></span>
                                <span class="rounded-full bg-base-300/70 px-2 py-0.5 text-[10px] capitalize opacity-60" x-text="round.status"></span>
                            </div>

                            <div class="space-y-3">
                                <template x-for="line in round.items" :key="line.uuid">
                                    <div>
                                        <div class="flex items-start justify-between gap-2">
                                            <div class="flex min-w-0 items-start gap-2">
                                                <span class="mt-0.5 grid h-5 min-w-[1.25rem] shrink-0 place-items-center rounded-md bg-primary/15 px-1 text-xs font-semibold text-primary" x-text="line.qty + '×'"></span>
                                                <div class="min-w-0">
                                                    <div class="font-medium leading-tight" x-text="line.name"></div>
                                                    <div class="text-xs text-base-content/40" x-text="'₹' + line.unit_price + ' each'"></div>
                                                </div>
                                            </div>
                                            <div class="flex shrink-0 flex-col items-end gap-1">
                                                <span class="font-medium text-primary" x-text="'₹' + roundLineTotal(line).toFixed(2)"></span>
                                                <span class="rounded-full bg-base-300/70 px-2 py-0.5 text-[10px] capitalize opacity-60" x-text="line.status"></span>
                                            </div>
                                        </div>

                                        <div x-show="line.addons && line.addons.length" class="mt-1 space-y-0.5 pl-7">
                                            <template x-for="addon in line.addons" :key="addon.name">
                                                <div class="flex items-center justify-between text-xs text-base-content/50">
                                                    <span>
                                                        <span x-text="'+ ' + addon.name"></span><span x-show="(addon.qty || 1) > 1" x-text="' ×' + addon.qty"></span>
                                                    </span>
                                                    <span x-text="'₹' + addon.price"></span>
                                                </div>
                                            </template>
                                        </div>
                                    </div>
                                </template>
                            </div>
                        </div>
                    </template>
                </div>

                <div class="mt-4 space-y-1.5 border-t border-white/5 pt-3 text-sm">
                    <div class="flex items-center justify-between">
                        <span class="opacity-60">Subtotal</span>
                        <span x-text="'₹' + (session.totals ? session.totals.subtotal : '0.00')"></span>
                    </div>
                    <div x-show="session.totals && parseFloat(session.totals.service_charge) > 0" class="flex items-center justify-between">
                        <span class="opacity-60">Service charge</span>
                        <span x-text="'₹' + (session.totals ? session.totals.service_charge : '0.00')"></span>
                    </div>
                    <div x-show="session.totals && parseFloat(session.totals.tax) > 0" class="flex items-center justify-between">
                        <span class="opacity-60">Tax</span>
                        <span x-text="'₹' + (session.totals ? session.totals.tax : '0.00')"></span>
                    </div>
                    <div class="flex items-center justify-between border-t border-white/5 pt-2">
                        <span class="font-medium">Total</span>
                        <span class="font-display text-xl text-primary" x-text="'₹' + (session.totals ? session.totals.total : '0.00')"></span>
                    </div>
                </div>

                {{-- Before the bill is asked for: request it --}}
                <template x-if="!billRequested">
                    <div class="mt-4">
                        <button
                            type="button"
                            x-on:click="requestBill()"
                            x-bind:disabled="billing"
                            class="flex w-full items-center justify-center gap-2 rounded-2xl border border-primary/40 bg-primary/10 px-5 py-3 font-semibold text-primary transition active:scale-[0.98] disabled:opacity-60"
                        >
                            <span x-show="!billing">🧾 Request bill</span>
                            <span x-show="billing" class="loading loading-spinner loading-sm"></span>
                        </button>
                        <p class="mt-3 text-center text-sm text-base-content/40">Still hungry? Add more above — one bill, no waiting.</p>
                    </div>
                </template>

                {{-- Bill requested: pay panel --}}
                <template x-if="billRequested">
                    <div class="mt-4 rounded-2xl border border-primary/20 bg-primary/5 p-4">
                        <div class="flex items-center gap-2 text-sm font-medium text-primary">
                            <span class="loading loading-ring loading-xs"></span> Bill requested — pay when ready
                        </div>

                        {{-- Split helper --}}
                        <div class="mt-4 flex items-center justify-between rounded-xl bg-base-300/30 p-3">
                            <div>
                                <div class="text-xs uppercase tracking-wider opacity-50">Split the bill</div>
                                <div class="text-sm">
                                    <span class="font-semibold text-primary" x-text="'₹' + splitShare"></span>
                                    <span class="opacity-60"> each</span>
                                </div>
                            </div>
                            <div class="flex items-center gap-3">
                                <button type="button" x-on:click="splitWays = Math.max(1, splitWays - 1)" class="grid size-8 place-items-center rounded-full bg-base-300 text-lg active:scale-90">−</button>
                                <span class="w-8 text-center text-sm" x-text="splitWays + (splitWays === 1 ? ' way' : ' ways')"></span>
                                <button type="button" x-on:click="splitWays = splitWays + 1" class="grid size-8 place-items-center rounded-full bg-base-300 text-lg active:scale-90">+</button>
                            </div>
                        </div>
                        <p x-show="splitWays > 1" class="mt-2 text-center text-xs text-base-content/40">Each person can pay their share at the counter, or one taps below to settle the full tab.</p>

                        @if ($paymentsEnabled)
                            <button
                                type="button"
                                x-on:click="payOnline()"
                                x-bind:disabled="paying"
                                class="mt-4 flex w-full items-center justify-between rounded-2xl bg-primary px-5 py-3.5 font-semibold text-primary-content shadow-lg shadow-primary/25 transition active:scale-[0.98] disabled:opacity-60"
                            >
                                <span class="flex items-center gap-2">
                                    <span x-show="paying" class="loading loading-spinner loading-sm"></span>
                                    <span x-text="paying ? 'Waiting for payment…' : 'Pay online'"></span>
                                </span>
                                <span x-text="'₹' + grandTotal"></span>
                            </button>
                            <div x-show="payError" x-transition class="mt-3 rounded-xl bg-error/10 p-3 text-sm text-error">
                                <span x-text="payError"></span>
                                <button type="button" x-on:click="payOnline()" class="ml-2 underline">Retry</button>
                            </div>
                        @else
                            <div class="mt-4 rounded-2xl bg-base-300/40 px-5 py-3.5 text-center text-sm text-base-content/60">
                                Please pay at the counter — the staff have your bill.
                            </div>
                        @endif
                    </div>
                </template>
            </div>
        </template>

        {{-- Paid success overlay --}}
        <div x-show="paid" x-transition.opacity class="fixed inset-0 z-[70] grid place-items-center bg-base-100/95 p-6 text-center backdrop-blur-xl">
            <div>
                <div class="mx-auto grid size-20 place-items-center rounded-full bg-success/15 text-4xl text-success">✓</div>
                <h2 class="mt-5 font-display text-2xl">Payment received</h2>
                <p class="mt-2 text-base-content/50">Thank you for dining with us. Your tab is settled.</p>
                <a href="{{ route('guest.review') }}" class="btn btn-outline btn-primary mt-6">Rate your visit</a>
            </div>
        </div>

        {{-- Item sheet --}}
        <div x-show="sheetItem" x-transition.opacity class="fixed inset-0 z-40 bg-black/60 backdrop-blur-sm" x-on:click="closeSheet()"></div>
        <div
            x-show="sheetItem"
            x-transition:enter="transition motion-safe:duration-300 ease-out"
            x-transition:enter-start="translate-y-full"
            x-transition:enter-end="translate-y-0"
            x-transition:leave="transition motion-safe:duration-200 ease-in"
            x-transition:leave-start="translate-y-0"
            x-transition:leave-end="translate-y-full"
            class="fixed inset-x-0 bottom-0 z-50 mx-auto max-h-[85vh] max-w-2xl overflow-y-auto rounded-t-3xl border-t border-white/10 bg-base-200 p-5 pb-8"
        >
            <div class="mx-auto mb-4 h-1.5 w-10 rounded-full bg-white/15"></div>

            <template x-if="sheetItem">
                <div>
                    <div class="flex items-start justify-between gap-3">
                        <h3 class="font-display text-xl" x-text="sheetItem.name"></h3>
                        <span class="shrink-0 font-semibold text-primary" x-text="'₹' + sheetItem.price"></span>
                    </div>
                    <p x-show="sheetItem.description" class="mt-1 text-sm text-base-content/50" x-text="sheetItem.description"></p>

                    <div x-show="sheetItem.variants.length" class="mt-5">
                        <p class="mb-2 text-sm font-medium text-base-content/70">Choose an option</p>
                        <div class="flex flex-col gap-2">
                            <template x-for="variant in sheetItem.variants" :key="variant.id">
                                <label
                                    class="flex cursor-pointer items-center justify-between rounded-2xl border px-4 py-3 transition"
                                    :class="sheetVariantId === variant.id ? 'border-primary bg-primary/10' : 'border-white/10 bg-base-300/40'"
                                >
                                    <span class="flex items-center gap-3">
                                        <input type="radio" :value="variant.id" x-model.number="sheetVariantId" class="radio radio-primary radio-sm">
                                        <span x-text="variant.name"></span>
                                    </span>
                                    <span class="text-sm opacity-70" x-text="'₹' + variant.price"></span>
                                </label>
                            </template>
                        </div>
                    </div>

                    <div x-show="sheetItem.addons.length" class="mt-5">
                        <p class="mb-2 text-sm font-medium text-base-content/70">Add-ons</p>
                        <div class="flex flex-col gap-2">
                            <template x-for="addon in sheetItem.addons" :key="addon.id">
                                <label
                                    class="flex cursor-pointer items-center justify-between rounded-2xl border px-4 py-3 transition"
                                    :class="sheetAddonIds.includes(addon.id) ? 'border-primary bg-primary/10' : 'border-white/10 bg-base-300/40'"
                                >
                                    <span class="flex items-center gap-3">
                                        <input type="checkbox" :value="addon.id" x-model.number="sheetAddonIds" class="checkbox checkbox-primary checkbox-sm">
                                        <span x-text="addon.name"></span>
                                    </span>
                                    <span class="text-sm opacity-70" x-text="'+₹' + addon.price"></span>
                                </label>
                            </template>
                        </div>
                    </div>

                    <label class="mt-5 block">
                        <span class="mb-2 block text-sm font-medium text-base-content/70">Notes</span>
                        <textarea x-model="sheetNotes" rows="2" placeholder="e.g. less spicy, no onion" class="w-full rounded-2xl border border-white/10 bg-base-300/40 p-3 text-sm outline-none transition focus:border-primary/50"></textarea>
                    </label>

                    <div class="mt-5 flex items-center justify-between">
                        <span class="text-sm font-medium text-base-content/70">Quantity</span>
                        <div class="flex items-center gap-4">
                            <button type="button" x-on:click="sheetQty = Math.max(1, sheetQty - 1)" class="grid size-9 place-items-center rounded-full bg-base-300 text-xl transition active:scale-90">−</button>
                            <span class="w-6 text-center font-semibold" x-text="sheetQty"></span>
                            <button type="button" x-on:click="sheetQty = sheetQty + 1" class="grid size-9 place-items-center rounded-full bg-base-300 text-xl transition active:scale-90">+</button>
                        </div>
                    </div>

                    <button
                        type="button"
                        x-on:click="addToCart()"
                        class="mt-6 flex w-full items-center justify-between rounded-2xl bg-primary px-5 py-3.5 font-semibold text-primary-content shadow-lg shadow-primary/25 transition active:scale-[0.98]"
                    >
                        <span>Add to cart</span>
                        <span x-text="'₹' + sheetPrice"></span>
                    </button>
                </div>
            </template>
        </div>

        {{-- Floating cart button --}}
        <div
            x-show="cartCount"
            x-transition:enter="transition motion-safe:duration-300 ease-out"
            x-transition:enter-start="translate-y-24 opacity-0"
            x-transition:enter-end="translate-y-0 opacity-100"
            class="fixed inset-x-0 bottom-0 z-30 mx-auto max-w-2xl p-4"
        >
            <button
                type="button"
                x-on:click="showCart = true; loadUpsell()"
                class="flex w-full items-center justify-between rounded-2xl bg-primary px-5 py-4 font-semibold text-primary-content shadow-2xl shadow-primary/30 transition active:scale-[0.98]"
            >
                <span class="flex items-center gap-2">
                    <span class="grid size-6 place-items-center rounded-full bg-primary-content/20 text-sm" x-text="cartCount"></span>
                    View cart
                </span>
                <span x-text="'₹' + cartTotal"></span>
            </button>
        </div>

        {{-- Cart sheet --}}
        <div x-show="showCart" x-transition.opacity class="fixed inset-0 z-40 bg-black/60 backdrop-blur-sm" x-on:click="showCart = false"></div>
        <div
            x-show="showCart"
            x-transition:enter="transition motion-safe:duration-300 ease-out"
            x-transition:enter-start="translate-y-full"
            x-transition:enter-end="translate-y-0"
            x-transition:leave="transition motion-safe:duration-200 ease-in"
            x-transition:leave-start="translate-y-0"
            x-transition:leave-end="translate-y-full"
            class="fixed inset-x-0 bottom-0 z-50 mx-auto max-h-[85vh] max-w-2xl overflow-y-auto rounded-t-3xl border-t border-white/10 bg-base-200 p-5 pb-8"
        >
            <div class="mx-auto mb-4 h-1.5 w-10 rounded-full bg-white/15"></div>
            <h3 class="font-display text-xl">Your order</h3>

            <div class="mt-4">
                <template x-for="(line, index) in cart" :key="index">
                    <div class="flex items-start justify-between gap-3 border-b border-white/5 py-3">
                        <div class="min-w-0">
                            <div class="font-medium" x-text="line.item.name"></div>
                            <div x-show="lineOptions(line)" class="text-xs text-base-content/50" x-text="lineOptions(line)"></div>
                            <div x-show="line.notes" class="text-xs italic text-base-content/40" x-text="line.notes"></div>
                        </div>
                        <div class="flex shrink-0 flex-col items-end gap-2">
                            <span class="text-sm font-medium text-primary" x-text="'₹' + linePrice(line).toFixed(2)"></span>
                            <div class="flex items-center gap-2">
                                <button type="button" x-on:click="decLine(index)" class="grid size-7 place-items-center rounded-full bg-base-300 transition active:scale-90">−</button>
                                <span class="w-4 text-center text-sm" x-text="line.qty"></span>
                                <button type="button" x-on:click="incLine(index)" class="grid size-7 place-items-center rounded-full bg-base-300 transition active:scale-90">+</button>
                            </div>
                        </div>
                    </div>
                </template>
            </div>

            {{-- Smart upsell --}}
            <template x-if="upsell.length">
                <div class="mt-4">
                    <p class="mb-2 text-xs font-medium uppercase tracking-wider text-primary/60">Goes well with</p>
                    <div class="flex gap-2 overflow-x-auto pb-1 [scrollbar-width:none] [&::-webkit-scrollbar]:hidden">
                        <template x-for="s in upsell" :key="s.uuid">
                            <button type="button" x-on:click="addSuggestion(s)" class="shrink-0 rounded-2xl border border-white/10 bg-base-300/40 px-3 py-2 text-left transition active:scale-95 hover:border-primary/40">
                                <div class="text-sm font-medium" x-text="s.name"></div>
                                <div class="text-xs text-primary" x-text="'Add · ₹' + s.price"></div>
                            </button>
                        </template>
                    </div>
                </div>
            </template>

            <div class="mt-4 flex items-center justify-between">
                <span class="text-sm opacity-60">Subtotal</span>
                <span class="font-display text-xl text-primary" x-text="'₹' + cartTotal"></span>
            </div>

            <div class="mt-5 flex gap-3">
                <button type="button" class="btn btn-ghost flex-1 rounded-2xl" x-on:click="showCart = false">Keep browsing</button>
                <button
                    type="button"
                    x-bind:disabled="placing"
                    x-on:click="placeOrder()"
                    class="flex flex-1 items-center justify-center rounded-2xl bg-primary px-5 py-3 font-semibold text-primary-content shadow-lg shadow-primary/25 transition active:scale-[0.98] disabled:opacity-60"
                >
                    <span x-show="!placing">Place order</span>
                    <span x-show="placing" class="loading loading-spinner loading-sm"></span>
                </button>
            </div>
        </div>
        {{-- Menu assistant sheet --}}
        <div x-show="showAssistant" x-transition.opacity class="fixed inset-0 z-40 bg-black/60 backdrop-blur-sm" x-on:click="showAssistant = false"></div>
        <div
            x-show="showAssistant"
            x-transition:enter="transition motion-safe:duration-300 ease-out"
            x-transition:enter-start="translate-y-full"
            x-transition:enter-end="translate-y-0"
            class="fixed inset-x-0 bottom-0 z-50 mx-auto flex max-h-[85vh] max-w-2xl flex-col rounded-t-3xl border-t border-white/10 bg-base-200 p-5 pb-8"
        >
            <div class="mx-auto mb-4 h-1.5 w-10 rounded-full bg-white/15"></div>
            <div class="flex items-center justify-between">
                <h3 class="font-display text-xl">✨ Menu assistant</h3>
                <button type="button" x-on:click="showAssistant = false" class="btn btn-ghost btn-sm">Close</button>
            </div>
            <p class="mt-1 text-xs text-base-content/40">Ask about dishes, spice levels, or what’s vegetarian — grounded in this menu.</p>

            <div class="mt-4 flex-1 space-y-3 overflow-y-auto">
                <template x-for="(msg, i) in assistantThread" :key="i">
                    <div class="chat" :class="msg.role === 'you' ? 'chat-end' : 'chat-start'">
                        <div class="chat-bubble" :class="msg.role === 'you' ? 'chat-bubble-primary' : ''" x-text="msg.text"></div>
                    </div>
                </template>
                <div x-show="assistantBusy" class="chat chat-start"><div class="chat-bubble"><span class="loading loading-dots loading-sm"></span></div></div>
            </div>

            <form x-on:submit.prevent="askAssistant()" class="mt-3 flex gap-2">
                <input x-model="assistantQ" type="text" placeholder="e.g. what's the spiciest veg dish?" class="flex-1 rounded-2xl border border-white/10 bg-base-300/40 px-4 py-3 text-sm outline-none focus:border-primary/50">
                <button type="submit" x-bind:disabled="assistantBusy" class="rounded-2xl bg-primary px-5 font-semibold text-primary-content disabled:opacity-50">Ask</button>
            </form>
        </div>

        {{-- Service request sheet --}}
        <div x-show="showService" x-transition.opacity class="fixed inset-0 z-40 bg-black/60 backdrop-blur-sm" x-on:click="showService = false"></div>
        <div
            x-show="showService"
            x-transition:enter="transition motion-safe:duration-300 ease-out"
            x-transition:enter-start="translate-y-full"
            x-transition:enter-end="translate-y-0"
            x-transition:leave="transition motion-safe:duration-200 ease-in"
            x-transition:leave-start="translate-y-0"
            x-transition:leave-end="translate-y-full"
            class="fixed inset-x-0 bottom-0 z-50 mx-auto max-w-2xl rounded-t-3xl border-t border-white/10 bg-base-200 p-5 pb-8"
        >
            <div class="mx-auto mb-4 h-1.5 w-10 rounded-full bg-white/15"></div>
            <h3 class="font-display text-xl">Need something?</h3>
            <div class="mt-4 grid grid-cols-2 gap-3">
                <button type="button" x-on:click="requestService('waiter')" class="rounded-2xl border border-white/10 bg-base-300/40 p-4 text-left transition hover:border-primary/40 active:scale-95">🙋 Call waiter</button>
                <button type="button" x-on:click="requestService('water')" class="rounded-2xl border border-white/10 bg-base-300/40 p-4 text-left transition hover:border-primary/40 active:scale-95">💧 Water</button>
                <button type="button" x-on:click="requestService('cutlery')" class="rounded-2xl border border-white/10 bg-base-300/40 p-4 text-left transition hover:border-primary/40 active:scale-95">🍴 Cutlery</button>
                <button type="button" x-on:click="requestService('cleanup')" class="rounded-2xl border border-white/10 bg-base-300/40 p-4 text-left transition hover:border-primary/40 active:scale-95">🧹 Clean table</button>
            </div>
            <div class="modal-action">
                <button type="button" x-on:click="showService = false" class="btn btn-ghost btn-sm">Close</button>
            </div>
        </div>

        {{-- Confirmation toast --}}
        <div x-show="serviceToast" x-transition class="fixed inset-x-0 top-4 z-[60] mx-auto flex max-w-2xl justify-center px-4">
            <div class="alert alert-success w-auto shadow-lg"><span x-text="serviceToast"></span></div>
        </div>
    </div>
</x-layouts.guest>
