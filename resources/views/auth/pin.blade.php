<x-layouts.auth title="PIN sign in">
    <div class="card bg-base-100 shadow-xl">
        <div class="card-body gap-4">
            <h1 class="card-title">Floor sign in</h1>

            @if ($errors->any())
                <div role="alert" class="alert alert-error">
                    <span>{{ $errors->first() }}</span>
                </div>
            @endif

            <form method="POST" action="{{ route('pin.login') }}" class="flex flex-col gap-4" id="pin-form">
                @csrf

                <label class="flex flex-col gap-1">
                    <span class="text-sm font-medium">Restaurant</span>
                    @if (($lockedSlug ?? null))
                        {{-- Resolved from the subdomain — locked so staff can't mistype it. --}}
                        <input
                            type="text"
                            name="restaurant"
                            value="{{ $lockedSlug }}"
                            readonly
                            class="input input-disabled w-full"
                        >
                        @if (($restaurantName ?? null))
                            <span class="text-xs opacity-60">{{ $restaurantName }}</span>
                        @endif
                    @else
                        <input
                            type="text"
                            name="restaurant"
                            value="{{ old('restaurant') }}"
                            required
                            autocomplete="off"
                            placeholder="restaurant-slug"
                            class="input w-full"
                        >
                    @endif
                </label>

                <input type="hidden" name="pin" id="pin-value" value="">

                <div class="flex justify-center gap-2" aria-hidden="true">
                    @for ($i = 0; $i < 4; $i++)
                        <span class="pin-dot flex size-4 items-center justify-center rounded-full border border-base-content/40"></span>
                    @endfor
                </div>

                <div class="grid grid-cols-3 gap-2">
                    @foreach ([1, 2, 3, 4, 5, 6, 7, 8, 9] as $digit)
                        <button
                            type="button"
                            class="btn btn-lg btn-outline min-h-14 text-xl"
                            data-pin-digit="{{ $digit }}"
                        >{{ $digit }}</button>
                    @endforeach

                    <button type="button" class="btn btn-lg btn-ghost min-h-14" data-pin-clear aria-label="Clear">C</button>
                    <button type="button" class="btn btn-lg btn-outline min-h-14 text-xl" data-pin-digit="0">0</button>
                    <button type="button" class="btn btn-lg btn-ghost min-h-14" data-pin-back aria-label="Delete">&larr;</button>
                </div>

                <button type="submit" class="btn btn-primary" id="pin-submit" disabled>Sign in</button>
            </form>

            <div class="divider my-0 text-xs">or</div>

            <a href="{{ route('login') }}" class="btn btn-outline btn-sm">
                Sign in with email &amp; password
            </a>
        </div>
    </div>

    @push('scripts')
    @endpush

    <script>
        (() => {
            const form = document.getElementById('pin-form');
            const hidden = document.getElementById('pin-value');
            const submit = document.getElementById('pin-submit');
            const dots = Array.from(form.querySelectorAll('.pin-dot'));
            let pin = '';

            const render = () => {
                hidden.value = pin;
                dots.forEach((dot, index) => {
                    dot.classList.toggle('bg-primary', index < pin.length);
                    dot.classList.toggle('border-primary', index < pin.length);
                });
                submit.disabled = pin.length !== 4;
            };

            form.addEventListener('click', (event) => {
                const digit = event.target.closest('[data-pin-digit]');
                if (digit && pin.length < 4) {
                    pin += digit.dataset.pinDigit;
                    return render();
                }
                if (event.target.closest('[data-pin-back]')) {
                    pin = pin.slice(0, -1);
                    return render();
                }
                if (event.target.closest('[data-pin-clear]')) {
                    pin = '';
                    return render();
                }
            });

            render();
        })();
    </script>
</x-layouts.auth>
