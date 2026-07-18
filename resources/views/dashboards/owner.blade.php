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

    <livewire:owner-dashboard />
</x-layouts.staff>
