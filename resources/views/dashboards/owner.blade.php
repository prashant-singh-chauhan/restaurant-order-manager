<x-layouts.staff title="Owner" heading="Owner Dashboard">
    <x-slot:nav>
        @include('partials.staff-nav')
    </x-slot:nav>

    <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
        <div class="card bg-base-200">
            <div class="card-body">
                <h2 class="card-title text-base">Welcome back</h2>
                <p class="text-sm opacity-80">Your restaurant, outlets, and staff live here. Menu building arrives in Phase 2.</p>
            </div>
        </div>
        <div class="card bg-base-200">
            <div class="card-body">
                <h2 class="card-title text-base">Today</h2>
                <p class="text-sm opacity-80">Live service metrics land with the reception board in Phase 5.</p>
            </div>
        </div>
    </div>
</x-layouts.staff>
