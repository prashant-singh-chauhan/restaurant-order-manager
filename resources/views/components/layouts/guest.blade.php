@props([
    'title' => null,
])

{{-- Guest surface is locked to the `dinesync` brand theme: no switcher, no theme
     script. Brand consistency and food photography both depend on the dark
     treatment (roadmap §0.2). --}}
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" data-theme="dinesync">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
        <meta name="csrf-token" content="{{ csrf_token() }}">
        <meta name="theme-color" content="#0b0b0d">
        <meta name="apple-mobile-web-app-capable" content="yes">
        <link rel="manifest" href="/manifest.webmanifest">
        <link rel="apple-touch-icon" href="/icon.svg">

        <title>{{ $title ? $title.' · '.config('app.name') : config('app.name') }}</title>

        @fonts
        @vite(['resources/css/app.css', 'resources/js/guest.js'])

        <style>[x-cloak] { display: none !important; }</style>
    </head>
    <body class="min-h-screen bg-base-100 font-sans text-base-content antialiased">
        <div class="mx-auto flex min-h-screen w-full max-w-2xl flex-col">
            <main class="flex-1 pb-24">
                {{ $slot }}
            </main>

            {{-- Sticky cart bar mounts here in Phase 4. --}}
            {{ $cart ?? '' }}
        </div>

        <div class="toast toast-top toast-center z-50" id="guest-toasts"></div>

        <script>
            if ('serviceWorker' in navigator) {
                window.addEventListener('load', () => navigator.serviceWorker.register('/sw.js').catch(() => {}));
            }
        </script>
    </body>
</html>
