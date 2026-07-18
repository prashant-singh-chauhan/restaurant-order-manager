@props([
    'title' => null,
    'heading' => null,
    'theme' => null, // force a theme (e.g. 'luxury' for the platform console)
])

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" @if ($theme) data-theme="{{ $theme }}" @else data-theme="dinesync" @endif>
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">

        <title>{{ $title ? $title.' · '.config('app.name') : config('app.name') }}</title>

        {{-- A forced theme (the platform console) skips the switcher so it stays visibly distinct. --}}
        @unless ($theme)
            @include('partials.theme-script')
        @endunless
        @fonts
        @vite(['resources/css/app.css', 'resources/js/app.js'])
    </head>
    <body class="min-h-screen bg-base-100 font-sans text-base-content antialiased">
        @if (session('impersonator_id'))
            <div class="sticky top-0 z-50 flex items-center justify-center gap-3 bg-error px-4 py-2 text-sm font-medium text-error-content">
                <span>Impersonating <strong>{{ auth()->user()->name }}</strong> — actions are performed as this user.</span>
                <form method="POST" action="{{ route('impersonate.stop') }}">
                    @csrf
                    <button class="btn btn-xs">Exit impersonation</button>
                </form>
            </div>
        @endif
        <div class="drawer lg:drawer-open">
            <input id="staff-drawer" type="checkbox" class="drawer-toggle">

            <div class="drawer-content flex min-h-screen flex-col">
                <header class="navbar sticky top-0 z-30 border-b border-base-300 bg-base-100/80 backdrop-blur">
                    <div class="flex-none lg:hidden">
                        <label for="staff-drawer" class="btn btn-square btn-ghost" aria-label="Open navigation">
                            <svg class="size-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M4 6h16M4 12h16M4 18h16">
                            </svg>
                        </label>
                    </div>

                    <div class="flex-1 px-2">
                        <span class="font-display text-lg">{{ $heading ?? '' }}</span>
                    </div>

                    <div class="flex flex-none items-center gap-2">
                        {{ $actions ?? '' }}
                        <x-theme-switcher />
                    </div>
                </header>

                <main class="flex-1 p-4 lg:p-6">
                    {{ $slot }}
                </main>
            </div>

            <div class="drawer-side z-40">
                <label for="staff-drawer" class="drawer-overlay" aria-label="Close navigation"></label>

                <aside class="min-h-full w-64 border-r border-base-300 bg-base-200 p-4">
                    <div class="mb-6 px-2 font-display text-xl font-semibold text-primary">
                        {{ config('app.name') }}
                    </div>

                    {{-- Navigation is role-driven and arrives in Phase 1. --}}
                    <ul class="menu w-full gap-1">
                        {{ $nav ?? '' }}
                    </ul>
                </aside>
            </div>
        </div>

        {{-- Staff toasts (new order, service request) mount here in Phase 5. --}}
        <div class="toast toast-top toast-end z-50" id="staff-toasts"></div>
    </body>
</html>
