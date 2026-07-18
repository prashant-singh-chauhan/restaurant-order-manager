<x-layouts.guest :title="'Rate ' . $session->restaurant->name">
    <div
        x-data="{
            rating: 0,
            comment: '',
            items: @js($items),
            itemRatings: {},
            submitting: false,
            done: false,
            isPublic: true,
            googleUrl: null,
            async submit() {
                if (!this.rating || this.submitting) return;
                this.submitting = true;
                const itemReviews = Object.entries(this.itemRatings)
                    .filter(([, r]) => r > 0)
                    .map(([uuid, r]) => ({ item_uuid: uuid, rating: r }));
                try {
                    const res = await fetch('{{ route('guest.api.reviews') }}', {
                        method: 'POST',
                        headers: {
                            Accept: 'application/json',
                            'Content-Type': 'application/json',
                            'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content,
                        },
                        credentials: 'same-origin',
                        body: JSON.stringify({ rating: this.rating, comment: this.comment || null, item_reviews: itemReviews }),
                    });
                    if (res.ok) {
                        const data = await res.json();
                        this.isPublic = data.is_public;
                        this.googleUrl = data.google_review_url;
                        this.done = true;
                    }
                } finally {
                    this.submitting = false;
                }
            },
        }"
        class="min-h-screen px-5 py-8"
    >
        {{-- Form --}}
        <div x-show="!done">
            <p class="text-[11px] font-medium uppercase tracking-[0.2em] text-primary/70">{{ $session->table->name }}</p>
            <h1 class="mt-1 font-display text-2xl">How was {{ $session->restaurant->name }}?</h1>

            {{-- Overall stars --}}
            <div class="mt-6 flex justify-center gap-2">
                <template x-for="star in 5" :key="star">
                    <button
                        type="button"
                        x-on:click="rating = star"
                        class="text-4xl transition active:scale-90"
                        :class="star <= rating ? 'text-primary' : 'text-base-content/20'"
                    >★</button>
                </template>
            </div>

            <textarea
                x-model="comment"
                rows="3"
                placeholder="Tell us more (optional)"
                class="mt-6 w-full rounded-2xl border border-white/10 bg-base-200/60 p-4 text-sm outline-none transition focus:border-primary/50"
            ></textarea>

            {{-- Per-dish ratings --}}
            <template x-if="items.length">
                <div class="mt-6">
                    <p class="mb-2 text-sm font-medium text-base-content/70">Rate your dishes</p>
                    <div class="space-y-2">
                        <template x-for="item in items" :key="item.uuid">
                            <div class="flex items-center justify-between rounded-2xl bg-base-200/50 px-4 py-3">
                                <span class="min-w-0 truncate text-sm" x-text="item.name"></span>
                                <div class="flex shrink-0 gap-1">
                                    <template x-for="star in 5" :key="star">
                                        <button
                                            type="button"
                                            x-on:click="itemRatings[item.uuid] = star"
                                            class="text-lg transition active:scale-90"
                                            :class="star <= (itemRatings[item.uuid] || 0) ? 'text-primary' : 'text-base-content/20'"
                                        >★</button>
                                    </template>
                                </div>
                            </div>
                        </template>
                    </div>
                </div>
            </template>

            <button
                type="button"
                x-on:click="submit()"
                x-bind:disabled="!rating || submitting"
                class="mt-8 flex w-full items-center justify-center rounded-2xl bg-primary px-5 py-3.5 font-semibold text-primary-content shadow-lg shadow-primary/25 transition active:scale-[0.98] disabled:opacity-50"
            >
                <span x-show="!submitting">Submit review</span>
                <span x-show="submitting" class="loading loading-spinner loading-sm"></span>
            </button>
        </div>

        {{-- Thank you --}}
        <div x-show="done" x-cloak class="grid min-h-[70vh] place-items-center text-center">
            <div>
                {{-- Happy: nudge to the public wall --}}
                <template x-if="googleUrl">
                    <div>
                        <div class="mx-auto grid size-20 place-items-center rounded-full bg-primary/15 text-4xl">⭐</div>
                        <h2 class="mt-5 font-display text-2xl">Thank you!</h2>
                        <p class="mt-2 text-base-content/50">Would you share it with the world?</p>
                        <a :href="googleUrl" target="_blank" rel="noopener" class="btn btn-primary mt-6">Leave a Google review</a>
                    </div>
                </template>

                {{-- Low rating: private, apologetic --}}
                <template x-if="!googleUrl">
                    <div>
                        <div class="mx-auto grid size-20 place-items-center rounded-full bg-warning/15 text-4xl">🙏</div>
                        <h2 class="mt-5 font-display text-2xl">Thank you for the honesty</h2>
                        <p class="mt-2 text-base-content/50">Your feedback goes straight to the manager — we’ll make it right.</p>
                    </div>
                </template>
            </div>
        </div>
    </div>
</x-layouts.guest>
