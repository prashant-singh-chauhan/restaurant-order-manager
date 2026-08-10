<x-layouts.guest :title="$restaurant->name">
    {{-- Top bar with a staff sign-in on the tenant's own subdomain --}}

    <div class="grid place-items-center px-6 py-16 text-center" style="min-height: 80vh;">
        <div>
            <p class="text-[11px] font-medium uppercase tracking-[0.3em] text-primary/70">Welcome to</p>
            <h1 class="mt-2 font-display text-4xl">{{ $restaurant->name }}</h1>
            <p class="mt-4 text-base-content/50">Scan the QR code on your table to see the menu and order.</p>

            <div class="mt-8 flex justify-center gap-2">
                <a href="{{ route('login') }}" class="btn btn-primary">Staff sign in</a>
                <a href="{{ route('pin.login') }}" class="btn btn-outline btn-primary">PIN sign in</a>
            </div>
            <div class="bg-base-200/30 py-12 px-6">
        <div class="max-w-4xl mx-auto grid grid-cols-1 md:grid-cols-3 gap-8 text-center md:text-left">
            <div>
                <h4 class="font-bold text-base-content/90">⚡ Fast & Contactless</h4>
                <p class="text-xs text-base-content/60 mt-1">Order directly from your smartphone without waiting for a physical menu card.</p>
            </div>
            <div>
                <h4 class="font-bold text-base-content/90">🌱 Freshly Prepared</h4>
                <p class="text-xs text-base-content/60 mt-1">Every dish is prepared fresh to order by our kitchen team exactly the way you like it.</p>
            </div>
            <div>
                <h4 class="font-bold text-base-content/90">🔒 Secure Verification</h4>
                <p class="text-xs text-base-content/60 mt-1">Our system ensures your order is safely mapped right to your specific table number.</p>
            </div>
        </div>
    </div>
        </div>
    </div>
</x-layouts.guest>
