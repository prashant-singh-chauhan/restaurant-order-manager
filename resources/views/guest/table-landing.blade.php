<x-layouts.guest :title="$table->name">
    <div class="flex min-h-[60vh] flex-col items-center justify-center gap-3 px-6 text-center">
        <span class="badge badge-primary badge-lg">{{ $table->name }}</span>
        <h1 class="font-display text-2xl">Welcome to {{ $table->restaurant->name }}</h1>
        <p class="opacity-70">
            @if ($table->zone)
                {{ $table->zone }} ·
            @endif
            Seats {{ $table->seats }}
        </p>
        <p class="mt-4 text-sm opacity-50">Your menu and running tab arrive in Phase 4.</p>
    </div>
</x-layouts.guest>
