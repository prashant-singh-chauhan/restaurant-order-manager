<x-layouts.auth title="Welcome">
    <div class="card bg-base-100 shadow-xl">
        <div class="card-body items-center gap-4 text-center">
            <div class="font-display text-3xl font-semibold text-primary">{{ config('app.name') }}</div>
            <p class="text-sm opacity-70">Scan · Order · Pay — right from the table.</p>

            @auth
                <a href="{{ url('/dashboard') }}" class="btn btn-primary btn-block mt-2">Go to dashboard</a>
            @else
                <div class="mt-2 flex w-full flex-col gap-2">
                    <a href="{{ route('login') }}" class="btn btn-primary btn-block">Staff sign in</a>
                    <a href="{{ route('pin.login') }}" class="btn btn-outline btn-primary btn-block">PIN sign in</a>
                </div>
            @endauth
        </div>
    </div>
</x-layouts.auth>
