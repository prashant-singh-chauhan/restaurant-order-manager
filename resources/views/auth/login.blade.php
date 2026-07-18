<x-layouts.auth title="Sign in">
    <div class="card bg-base-100 shadow-xl">
        <div class="card-body gap-4">
            <h1 class="card-title">Staff sign in</h1>

            @if ($errors->any())
                <div role="alert" class="alert alert-error">
                    <span>{{ $errors->first() }}</span>
                </div>
            @endif

            <form method="POST" action="{{ route('login') }}" class="flex flex-col gap-4">
                @csrf

                <label class="flex flex-col gap-1">
                    <span class="text-sm font-medium">Email</span>
                    <input
                        type="email"
                        name="email"
                        value="{{ old('email') }}"
                        required
                        autofocus
                        autocomplete="username"
                        class="input w-full"
                    >
                </label>

                <label class="flex flex-col gap-1">
                    <span class="text-sm font-medium">Password</span>
                    <input
                        type="password"
                        name="password"
                        required
                        autocomplete="current-password"
                        class="input w-full"
                    >
                </label>

                <label class="flex cursor-pointer items-center gap-2">
                    <input type="checkbox" name="remember" class="checkbox checkbox-sm">
                    <span class="text-sm">Remember me</span>
                </label>

                <button type="submit" class="btn btn-primary">Sign in</button>
            </form>

            <div class="divider my-0 text-xs">or</div>

            <a href="{{ route('pin.login') }}" class="btn btn-outline btn-sm">
                Sign in with a PIN
            </a>

            <p class="text-center text-sm opacity-60">
                New here? <a href="{{ route('register') }}" class="link link-primary">Register your restaurant</a>
            </p>
        </div>
    </div>
</x-layouts.auth>
