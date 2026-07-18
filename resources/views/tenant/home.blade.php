<x-layouts.guest :title="$restaurant->name">
    <div class="grid min-h-screen place-items-center px-6 text-center">
        <div>
            <p class="text-[11px] font-medium uppercase tracking-[0.3em] text-primary/70">Welcome to</p>
            <h1 class="mt-2 font-display text-4xl">{{ $restaurant->name }}</h1>
            <p class="mt-4 text-base-content/50">Scan the QR code on your table to see the menu and order.</p>
        </div>
    </div>
</x-layouts.guest>
