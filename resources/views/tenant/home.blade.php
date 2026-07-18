<x-layouts.guest :title="$restaurant->name">
    {{-- Top bar with a staff sign-in on the tenant's own subdomain --}}

    <div class="grid place-items-center px-6 pb-16 text-center" style="min-height: 70vh;">
        <div>
            <p class="text-[11px] font-medium uppercase tracking-[0.3em] text-primary/70">Welcome to</p>
            <h1 class="mt-2 font-display text-4xl">{{ $restaurant->name }}</h1>
            <p class="mt-4 text-base-content/50">Scan the QR code on your table to see the menu and order.</p>

            <div class="mt-8 flex justify-center gap-2">
                <a href="{{ route('login') }}" class="btn btn-primary">Staff sign in</a>
                <a href="{{ route('pin.login') }}" class="btn btn-outline btn-primary">PIN sign in</a>
            </div>
        </div>
    </div>
</x-layouts.guest>
