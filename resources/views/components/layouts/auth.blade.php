@props([
    'title' => null,
])

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" data-theme="dinesync">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">

        <title>{{ $title ? $title.' · '.config('app.name') : config('app.name') }}</title>

        @include('partials.theme-script')
        @fonts
        @vite(['resources/css/app.css', 'resources/js/app.js'])
    </head>
    <body class="min-h-screen bg-base-200 font-sans text-base-content antialiased">
        <div class="flex min-h-screen items-center justify-center p-4">
            <div class="w-full max-w-sm">
                <div class="mb-6 text-center font-display text-2xl font-semibold text-primary">
                    {{ config('app.name') }}
                </div>

                {{ $slot }}
            </div>
        </div>
    </body>
</html>
