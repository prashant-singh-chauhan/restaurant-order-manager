<x-layouts.auth title="Register your restaurant">
    <div class="card bg-base-100 shadow-xl">
        <div class="card-body gap-4">
            <h1 class="card-title">Start your 14-day trial</h1>
            <p class="text-sm opacity-60">Create your restaurant and owner account. No card required.</p>

            @if ($errors->any())
                <div role="alert" class="alert alert-error">
                    <span>{{ $errors->first() }}</span>
                </div>
            @endif

            <form method="POST" action="{{ route('register') }}" class="flex flex-col gap-4">
                @csrf

                <label class="flex flex-col gap-1">
                    <span class="text-sm font-medium">Restaurant name</span>
                    <input type="text" name="restaurant_name" value="{{ old('restaurant_name') }}" required autofocus class="input w-full">
                </label>

                <label class="flex flex-col gap-1">
                    <span class="text-sm font-medium">Your name</span>
                    <input type="text" name="name" value="{{ old('name') }}" required autocomplete="name" class="input w-full">
                </label>

                <label class="flex flex-col gap-1">
                    <span class="text-sm font-medium">Email</span>
                    <input type="email" name="email" value="{{ old('email') }}" required autocomplete="username" class="input w-full">
                </label>

                <label class="flex flex-col gap-1">
                    <span class="text-sm font-medium">Password</span>
                    <input type="password" name="password" required autocomplete="new-password" class="input w-full">
                </label>

                <label class="flex flex-col gap-1">
                    <span class="text-sm font-medium">Confirm password</span>
                    <input type="password" name="password_confirmation" required autocomplete="new-password" class="input w-full">
                </label>

                <button type="submit" class="btn btn-primary">Create restaurant</button>
            </form>

            <div class="divider my-0 text-xs">already have an account?</div>

            <a href="{{ route('login') }}" class="btn btn-outline btn-sm">Sign in</a>
        </div>
    </div>
</x-layouts.auth>
