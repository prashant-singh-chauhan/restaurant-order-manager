<x-layouts.guest :title="$session->table->name">
    <div x-data="guestMenu" x-cloak class="flex min-h-screen flex-col">
        {{-- Sticky header: restaurant, table, share code --}}
        <header class="sticky top-0 z-30 border-b border-base-300 bg-base-100/90 px-4 py-3 backdrop-blur">
            <div class="flex items-center justify-between gap-2">
                <div>
                    <div class="font-display text-lg leading-tight">{{ $session->restaurant->name }}</div>
                    <div class="text-xs opacity-60">{{ $session->table->name }}</div>
                </div>
                <div class="text-right">
                    <div class="text-[10px] uppercase tracking-wide opacity-50">Share code</div>
                    <div class="font-mono text-base tracking-widest text-primary">{{ $session->share_code }}</div>
                </div>
            </div>
        </header>

        {{-- Skeleton while the menu loads --}}
        <div x-show="loading" class="flex flex-col gap-3 p-4">
            <div class="skeleton h-8 w-2/3"></div>
            <div class="skeleton h-28 w-full"></div>
            <div class="skeleton h-28 w-full"></div>
        </div>

        <div x-show="!loading" class="flex flex-1 flex-col gap-3 p-4 pb-28">
            {{-- Category chips --}}
            <div class="tabs tabs-boxed overflow-x-auto">
                <template x-for="cat in categories" :key="cat.uuid">
                    <button
                        type="button"
                        class="tab whitespace-nowrap"
                        :class="activeCategory === cat.uuid ? 'tab-active' : ''"
                        x-on:click="activeCategory = cat.uuid"
                        x-text="cat.name"
                    ></button>
                </template>
            </div>

            {{-- Search + veg filter --}}
            <div class="flex items-center gap-2">
                <input type="search" x-model="search" placeholder="Search dishes" class="input input-sm w-full">
                <label class="flex shrink-0 cursor-pointer items-center gap-1 text-sm">
                    <input type="checkbox" x-model="vegOnly" class="toggle toggle-success toggle-sm">
                    Veg
                </label>
            </div>

            {{-- Item grid --}}
            <div class="grid gap-3">
                <template x-for="item in visibleItems" :key="item.uuid">
                    <div class="card bg-base-200 shadow-sm" :class="item.is_available ? '' : 'opacity-50'">
                        <div class="card-body gap-2 p-4">
                            <div class="flex items-start justify-between gap-2">
                                <h3 class="flex items-center gap-2 font-medium">
                                    <span
                                        class="inline-flex size-3 shrink-0 items-center justify-center rounded-sm border"
                                        :class="item.veg ? 'border-success' : 'border-error'"
                                    >
                                        <span class="block size-1.5 rounded-full" :class="item.veg ? 'bg-success' : 'bg-error'"></span>
                                    </span>
                                    <span x-text="item.name"></span>
                                </h3>
                                <span x-show="item.calories" class="badge badge-ghost badge-sm shrink-0" x-text="item.calories + ' kcal'"></span>
                            </div>
                            <p x-show="item.description" class="text-sm opacity-70" x-text="item.description"></p>
                            <div class="mt-1 flex items-center justify-between">
                                <span class="font-semibold text-primary" x-text="'₹' + item.price"></span>
                                <button
                                    type="button"
                                    class="btn btn-primary btn-sm"
                                    x-show="item.is_available"
                                    x-on:click="openSheet(item)"
                                >Add</button>
                                <span x-show="!item.is_available" class="badge badge-error">Sold out</span>
                            </div>
                        </div>
                    </div>
                </template>
            </div>

            {{-- Running tab --}}
            <template x-if="session && session.rounds && session.rounds.length">
                <div class="mt-2">
                    <div class="divider text-sm opacity-70">Your tab</div>
                    <ul class="timeline timeline-vertical timeline-compact">
                        <template x-for="round in session.rounds" :key="round.uuid">
                            <li>
                                <div class="timeline-start text-xs opacity-60" x-text="'Round ' + round.round_no"></div>
                                <div class="timeline-middle">
                                    <span class="badge badge-xs badge-primary"></span>
                                </div>
                                <div class="timeline-end mb-4 w-full">
                                    <template x-for="line in round.items" :key="line.uuid">
                                        <div class="flex justify-between text-sm">
                                            <span><span x-text="line.qty"></span>× <span x-text="line.name"></span></span>
                                            <span class="badge badge-ghost badge-sm" x-text="line.status"></span>
                                        </div>
                                    </template>
                                </div>
                            </li>
                        </template>
                    </ul>
                    <div class="mt-2 flex justify-between font-medium">
                        <span>Total so far</span>
                        <span x-text="'₹' + (session.totals ? session.totals.total : '0.00')"></span>
                    </div>
                    <p class="mt-3 text-center text-sm opacity-60">Still hungry? Add more above — it all lands on one bill.</p>
                </div>
            </template>
        </div>

        {{-- Item sheet (bottom) --}}
        <template x-if="sheetItem">
            <div class="modal modal-open modal-bottom sm:modal-middle">
                <div class="modal-box">
                    <h3 class="font-medium" x-text="sheetItem.name"></h3>

                    <div x-show="sheetItem.variants.length" class="mt-3 flex flex-col gap-1">
                        <span class="text-sm font-medium">Choose an option</span>
                        <template x-for="variant in sheetItem.variants" :key="variant.id">
                            <label class="flex cursor-pointer items-center justify-between py-1">
                                <span class="flex items-center gap-2">
                                    <input type="radio" :value="variant.id" x-model.number="sheetVariantId" class="radio radio-sm">
                                    <span x-text="variant.name"></span>
                                </span>
                                <span class="text-sm opacity-70" x-text="'₹' + variant.price"></span>
                            </label>
                        </template>
                    </div>

                    <div x-show="sheetItem.addons.length" class="mt-3 flex flex-col gap-1">
                        <span class="text-sm font-medium">Add-ons</span>
                        <template x-for="addon in sheetItem.addons" :key="addon.id">
                            <label class="flex cursor-pointer items-center justify-between py-1">
                                <span class="flex items-center gap-2">
                                    <input type="checkbox" :value="addon.id" x-model.number="sheetAddonIds" class="checkbox checkbox-sm">
                                    <span x-text="addon.name"></span>
                                </span>
                                <span class="text-sm opacity-70" x-text="'+₹' + addon.price"></span>
                            </label>
                        </template>
                    </div>

                    <label class="mt-3 flex flex-col gap-1">
                        <span class="text-sm font-medium">Notes</span>
                        <textarea x-model="sheetNotes" class="textarea textarea-sm" placeholder="e.g. less spicy"></textarea>
                    </label>

                    <div class="mt-3 flex items-center gap-3">
                        <div class="join">
                            <button type="button" class="btn btn-sm join-item" x-on:click="sheetQty = Math.max(1, sheetQty - 1)">−</button>
                            <span class="btn btn-sm join-item no-animation pointer-events-none" x-text="sheetQty"></span>
                            <button type="button" class="btn btn-sm join-item" x-on:click="sheetQty = sheetQty + 1">+</button>
                        </div>
                        <button type="button" class="btn btn-primary flex-1" x-on:click="addToCart()">Add to cart</button>
                    </div>

                    <div class="modal-action">
                        <button type="button" class="btn btn-ghost btn-sm" x-on:click="closeSheet()">Cancel</button>
                    </div>
                </div>
            </div>
        </template>

        {{-- Sticky cart bar --}}
        <div x-show="cartCount" class="fixed inset-x-0 bottom-0 z-30 mx-auto max-w-2xl p-3">
            <button type="button" class="btn btn-primary w-full justify-between shadow-lg" x-on:click="showCart = true">
                <span><span x-text="cartCount"></span> in cart</span>
                <span>View cart · ₹<span x-text="cartTotal"></span></span>
            </button>
        </div>

        {{-- Cart --}}
        <template x-if="showCart">
            <div class="modal modal-open modal-bottom sm:modal-middle">
                <div class="modal-box">
                    <h3 class="font-medium">Your order</h3>
                    <ul class="mt-3 flex flex-col gap-2">
                        <template x-for="(line, index) in cart" :key="index">
                            <li class="flex items-center justify-between gap-2">
                                <span class="text-sm"><span x-text="line.qty"></span>× <span x-text="line.item.name"></span></span>
                                <span class="flex items-center gap-2">
                                    <span class="text-sm opacity-70" x-text="'₹' + linePrice(line).toFixed(2)"></span>
                                    <button type="button" class="btn btn-ghost btn-xs text-error" x-on:click="removeLine(index)">✕</button>
                                </span>
                            </li>
                        </template>
                    </ul>
                    <div class="mt-3 flex justify-between font-medium">
                        <span>Subtotal</span>
                        <span x-text="'₹' + cartTotal"></span>
                    </div>
                    <div class="modal-action">
                        <button type="button" class="btn btn-ghost" x-on:click="showCart = false">Keep browsing</button>
                        <button type="button" class="btn btn-primary" x-bind:disabled="placing" x-on:click="placeOrder()">
                            <span x-show="!placing">Place order</span>
                            <span x-show="placing" class="loading loading-spinner loading-sm"></span>
                        </button>
                    </div>
                </div>
            </div>
        </template>
    </div>
</x-layouts.guest>
