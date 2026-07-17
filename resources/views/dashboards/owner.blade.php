<x-layouts.staff title="Owner" heading="Owner Dashboard">
    <x-slot:nav>
        @include('partials.staff-nav')
    </x-slot:nav>

    @unless (data_get(auth()->user()->restaurant->settings, 'onboarding_completed_at'))
        <div role="alert" class="alert alert-info mb-4">
            <span>Finish setting up your restaurant to get the most out of DineSync.</span>
            <a href="{{ route('onboarding') }}" class="btn btn-sm btn-primary">Complete setup</a>
        </div>
    @endunless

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
