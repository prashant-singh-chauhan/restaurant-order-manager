@php
    $features = [
        ['icon' => '📱', 'title' => 'QR ordering', 'body' => 'Guests scan, browse a live menu in their language, and order round after round — no app, no waiting.'],
        ['icon' => '🍳', 'title' => 'Kitchen Display', 'body' => 'Tickets stream to the KDS with prep timers, all-day counts, allergen flags and one-tap bumping.'],
        ['icon' => '🛎️', 'title' => 'Reception board', 'body' => 'Accept rounds, answer service calls and settle bills from one realtime board.'],
        ['icon' => '💳', 'title' => 'Pay at the table', 'body' => 'UPI & card checkout that survives replays and races — one bill, split or whole.'],
        ['icon' => '⭐', 'title' => 'Verified reviews', 'body' => 'Only real diners can review. Low ratings go private to you; happy ones go to Google.'],
        ['icon' => '🎁', 'title' => 'Loyalty & rewards', 'body' => 'Points on every settled bill, bronze-to-gold tiers, and win-back — bound to a phone.'],
        ['icon' => '✨', 'title' => 'Gemini AI', 'body' => 'Auto-write descriptions, estimate calories, analyse sentiment and answer menu questions.'],
        ['icon' => '📊', 'title' => 'Owner analytics', 'body' => 'Revenue, average order value, table turnover, peak hours and your top & dead dishes.'],
        ['icon' => '🏢', 'title' => 'Multi-outlet SaaS', 'body' => 'Plans, limits and a super-admin console — run one café or a fifty-outlet chain.'],
    ];

    $restaurants = ['Spice Route', 'The Copper Tandoor', 'Olive & Basil', 'Saffron House', 'Brew & Bite', 'Coastal Curry Co.'];

    $testimonials = [
        ['quote' => 'Table turnover jumped 20%. Guests order more when they’re not waiting to flag a waiter.', 'name' => 'Aarav Mehta', 'role' => 'Owner, Spice Route'],
        ['quote' => 'The kitchen display alone was worth it — no more lost chits on a Saturday night.', 'name' => 'Priya Nair', 'role' => 'Head Chef, The Copper Tandoor'],
        ['quote' => 'Loyalty and AI descriptions came free with the plan. Our regulars love the points.', 'name' => 'Rohan Kapoor', 'role' => 'Owner, Olive & Basil'],
    ];
@endphp

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" data-theme="dinesync" class="scroll-smooth">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">
        <meta name="theme-color" content="#0b0b0d">
        <title>{{ config('app.name') }} — Scan · Order · Pay</title>
        <meta name="description" content="DineSync is the all-in-one QR ordering, kitchen display, payments, loyalty and AI platform for restaurants.">
        @fonts
        @vite(['resources/css/app.css', 'resources/js/app.js'])
        <style>[id] { scroll-margin-top: 5rem; }</style>
    </head>
    <body class="min-h-screen bg-base-100 font-sans text-base-content antialiased">
        {{-- Header --}}
        <header class="sticky top-0 z-50 border-b border-white/5 bg-base-100/70 backdrop-blur-xl">
            <div class="mx-auto flex max-w-6xl items-center justify-between px-6 py-4">
                <a href="#top" class="font-display text-xl font-semibold text-primary">{{ config('app.name') }}</a>
                <nav class="hidden items-center gap-8 text-sm md:flex">
                    <a href="#features" class="opacity-70 transition hover:opacity-100">Features</a>
                    <a href="#how" class="opacity-70 transition hover:opacity-100">How it works</a>
                    <a href="#pricing" class="opacity-70 transition hover:opacity-100">Pricing</a>
                    <a href="#contact" class="opacity-70 transition hover:opacity-100">Contact</a>
                </nav>
                <div class="flex items-center gap-2">
                    <a href="{{ route('register') }}" class="btn btn-primary btn-sm">Start free</a>
                </div>
            </div>
        </header>

        <main id="top">
            {{-- Hero --}}
            <section class="relative overflow-hidden">
                <div class="pointer-events-none absolute inset-0 bg-linear-to-br from-primary/15 via-transparent to-transparent"></div>
                <div class="relative mx-auto grid max-w-6xl items-center gap-16 px-6 py-24 lg:grid-cols-2 lg:py-36">
                    <div>
                        <span class="inline-flex items-center gap-2 rounded-full border border-primary/30 bg-primary/10 px-4 py-1.5 text-xs font-medium text-primary">
                            ✨ QR ordering · payments · loyalty · AI
                        </span>
                        <h1 class="mt-6 font-display text-4xl leading-tight sm:text-5xl lg:text-6xl">
                            Run your restaurant <span class="text-primary">from the table.</span>
                        </h1>
                        <p class="mt-6 max-w-lg text-lg leading-relaxed text-base-content/60">
                            Guests scan a QR to order and pay. Your kitchen, floor and owners get one realtime system —
                            with loyalty, reviews and AI built in.
                        </p>
                        <div class="mt-10 flex flex-wrap gap-3">
                            <a href="{{ route('register') }}" class="btn btn-primary btn-lg">Start your free trial</a>
                            <a href="#features" class="btn btn-outline btn-lg">See features</a>
                        </div>
                        <p class="mt-5 text-sm text-base-content/40">No card required · 14-day trial · Set up in minutes</p>
                    </div>

                    {{-- Phone mockup --}}
                    <div class="relative mx-auto w-full max-w-xs">
                        <div class="rounded-[2.5rem] border border-white/10 bg-base-200 p-3 shadow-2xl shadow-primary/10">
                            <div class="overflow-hidden rounded-[2rem] bg-base-100">
                                <div class="flex items-center justify-between border-b border-white/5 px-5 py-4">
                                    <div>
                                        <div class="text-[10px] uppercase tracking-widest text-primary/70">Now serving</div>
                                        <div class="font-display text-lg">Spice Route</div>
                                    </div>
                                    <div class="rounded-xl bg-base-200 px-3 py-1.5 text-right">
                                        <div class="text-[9px] uppercase opacity-50">Table 7</div>
                                        <div class="font-mono text-xs tracking-[0.3em] text-primary">4821</div>
                                    </div>
                                </div>
                                @foreach (['Hyderabadi Biryani' => '₹320', 'Paneer Butter Masala' => '₹280', 'Garlic Naan' => '₹60'] as $dish => $price)
                                    <div class="flex items-center justify-between px-5 py-3.5">
                                        <div class="flex items-center gap-3">
                                            <div class="grid size-10 place-items-center rounded-xl bg-linear-to-br from-primary/25 to-base-300 font-display text-primary">{{ $dish[0] }}</div>
                                            <span class="text-sm">{{ $dish }}</span>
                                        </div>
                                        <span class="rounded-full bg-primary/15 px-3 py-1 text-xs font-semibold text-primary">{{ $price }}</span>
                                    </div>
                                @endforeach
                                <div class="m-4 flex items-center justify-between rounded-2xl bg-primary px-5 py-3.5 font-semibold text-primary-content">
                                    <span>View cart</span><span>₹660</span>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </section>

            {{-- Trusted by --}}
            <section class="border-y border-white/5 bg-base-200/40">
                <div class="mx-auto max-w-6xl px-6 py-12">
                    <p class="text-center text-xs uppercase tracking-[0.2em] text-base-content/40">Trusted by restaurants everywhere</p>
                    <div class="mt-8 flex flex-wrap items-center justify-center gap-x-12 gap-y-5">
                        @foreach ($restaurants as $name)
                            <span class="font-display text-lg text-base-content/50">{{ $name }}</span>
                        @endforeach
                    </div>
                </div>
            </section>

            {{-- Features --}}
            <section id="features" class="mx-auto max-w-6xl px-6 py-24 lg:py-32">
                <div class="mx-auto max-w-2xl text-center">
                    <h2 class="font-display text-3xl sm:text-4xl">Everything, in one system</h2>
                    <p class="mt-4 text-base-content/60">From the guest's first scan to the owner's monthly numbers — no bolt-ons.</p>
                </div>
                <div class="mt-16 grid gap-6 sm:grid-cols-2 lg:grid-cols-3">
                    @foreach ($features as $f)
                        <div class="rounded-3xl border border-white/5 bg-base-200/50 p-8 transition hover:border-primary/30">
                            <div class="grid size-12 place-items-center rounded-2xl bg-primary/10 text-2xl">{{ $f['icon'] }}</div>
                            <h3 class="mt-5 font-display text-lg">{{ $f['title'] }}</h3>
                            <p class="mt-3 text-sm leading-relaxed text-base-content/60">{{ $f['body'] }}</p>
                        </div>
                    @endforeach
                </div>
            </section>

            {{-- How it works --}}
            <section id="how" class="border-y border-white/5 bg-base-200/40">
                <div class="mx-auto max-w-6xl px-6 py-24 lg:py-32">
                    <div class="mx-auto max-w-2xl text-center">
                        <h2 class="font-display text-3xl sm:text-4xl">Live in three steps</h2>
                    </div>
                    <div class="mt-16 grid gap-8 md:grid-cols-3">
                        @foreach ([['1', 'Scan the QR', 'The guest scans the table code and the menu opens instantly — no download.'], ['2', 'Order & track', 'They order round after round and watch each dish move from kitchen to table.'], ['3', 'Pay & review', 'They pay by UPI or card, earn loyalty points, and leave a verified review.']] as $step)
                            <div class="rounded-3xl border border-white/5 bg-base-100 p-8">
                                <div class="grid size-10 place-items-center rounded-full bg-primary font-display text-primary-content">{{ $step[0] }}</div>
                                <h3 class="mt-5 font-display text-lg">{{ $step[1] }}</h3>
                                <p class="mt-3 text-sm leading-relaxed text-base-content/60">{{ $step[2] }}</p>
                            </div>
                        @endforeach
                    </div>
                </div>
            </section>

            {{-- Testimonials --}}
            <section class="mx-auto max-w-6xl px-6 py-24 lg:py-32">
                <div class="mx-auto max-w-2xl text-center">
                    <h2 class="font-display text-3xl sm:text-4xl">Loved on the floor</h2>
                </div>
                <div class="mt-16 grid gap-6 md:grid-cols-3">
                    @foreach ($testimonials as $t)
                        <div class="flex flex-col rounded-3xl border border-white/5 bg-base-200/50 p-8">
                            <div class="text-lg text-primary">★★★★★</div>
                            <p class="mt-4 flex-1 leading-relaxed text-base-content/80">“{{ $t['quote'] }}”</p>
                            <div class="mt-6">
                                <div class="font-medium">{{ $t['name'] }}</div>
                                <div class="text-sm text-base-content/50">{{ $t['role'] }}</div>
                            </div>
                        </div>
                    @endforeach
                </div>
            </section>

            {{-- Pricing --}}
            <section id="pricing" class="border-y border-white/5 bg-base-200/40">
                <div class="mx-auto max-w-6xl px-6 py-24 lg:py-32">
                    <div class="mx-auto max-w-2xl text-center">
                        <h2 class="font-display text-3xl sm:text-4xl">Simple pricing</h2>
                        <p class="mt-4 text-base-content/60">Start free. Upgrade when you grow.</p>
                    </div>
                    <div class="mx-auto mt-16 grid max-w-4xl gap-6 md:grid-cols-3">
                        @forelse ($plans as $plan)
                            <div @class([
                                'rounded-3xl border p-8',
                                'border-primary bg-primary/5 ring-1 ring-primary md:-mt-4 md:mb-4' => $plan->slug === 'pro',
                                'border-white/5 bg-base-100' => $plan->slug !== 'pro',
                            ])>
                                <div class="flex items-center justify-between">
                                    <h3 class="font-display text-xl">{{ $plan->name }}</h3>
                                    @if ($plan->slug === 'pro')<span class="badge badge-primary badge-sm">Popular</span>@endif
                                </div>
                                <div class="mt-4 text-3xl font-semibold">
                                    ₹{{ number_format($plan->price_monthly / 100) }}<span class="text-base text-base-content/40">/mo</span>
                                </div>
                                <ul class="mt-6 space-y-2.5 text-sm text-base-content/70">
                                    <li>✓ {{ $plan->limits['tables'] ?? '∞' }} tables</li>
                                    <li>✓ {{ $plan->limits['outlets'] ?? '∞' }} outlet(s)</li>
                                    <li>✓ {{ $plan->limits['staff'] ?? '∞' }} staff</li>
                                    @if (($plan->features['kds'] ?? false))<li>✓ Kitchen display</li>@endif
                                    @if (($plan->features['loyalty'] ?? false))<li>✓ Loyalty & rewards</li>@endif
                                    @if (($plan->features['ai'] ?? false))<li>✓ AI menu tools</li>@endif
                                </ul>
                                <a href="{{ route('register') }}" @class(['btn btn-block mt-8', 'btn-primary' => $plan->slug === 'pro', 'btn-outline' => $plan->slug !== 'pro'])>
                                    Get started
                                </a>
                            </div>
                        @empty
                            <div class="col-span-full text-center text-base-content/50">Pricing available on request — get in touch below.</div>
                        @endforelse
                    </div>
                </div>
            </section>

            {{-- Contact --}}
            <section id="contact" class="mx-auto max-w-3xl px-6 py-24 lg:py-32">
                <div class="text-center">
                    <h2 class="font-display text-3xl sm:text-4xl">Talk to us</h2>
                    <p class="mt-4 text-base-content/60">Tell us about your restaurant and we'll set you up.</p>
                </div>

                @if (session('contact_status'))
                    <div class="alert alert-success mt-8">{{ session('contact_status') }}</div>
                @endif
                @if ($errors->any())
                    <div class="alert alert-error mt-8"><span>{{ $errors->first() }}</span></div>
                @endif

                <form method="POST" action="{{ route('contact') }}" class="mt-10 grid gap-5 sm:grid-cols-2">
                    @csrf
                    <label class="flex flex-col gap-1.5">
                        <span class="text-sm font-medium">Your name</span>
                        <input type="text" name="name" value="{{ old('name') }}" required class="input input-bordered w-full">
                    </label>
                    <label class="flex flex-col gap-1.5">
                        <span class="text-sm font-medium">Email</span>
                        <input type="email" name="email" value="{{ old('email') }}" required class="input input-bordered w-full">
                    </label>
                    <label class="flex flex-col gap-1.5 sm:col-span-2">
                        <span class="text-sm font-medium">Restaurant name <span class="opacity-40">(optional)</span></span>
                        <input type="text" name="restaurant_name" value="{{ old('restaurant_name') }}" class="input input-bordered w-full">
                    </label>
                    <label class="flex flex-col gap-1.5 sm:col-span-2">
                        <span class="text-sm font-medium">Message</span>
                        <textarea name="message" rows="4" required class="textarea textarea-bordered w-full">{{ old('message') }}</textarea>
                    </label>
                    <div class="sm:col-span-2">
                        <button type="submit" class="btn btn-primary btn-block btn-lg">Send message</button>
                    </div>
                </form>
            </section>
        </main>

        {{-- Footer --}}
        <footer class="border-t border-white/5 bg-base-200/40">
            <div class="mx-auto flex max-w-6xl flex-col items-center justify-between gap-4 px-6 py-10 sm:flex-row">
                <span class="font-display text-lg text-primary">{{ config('app.name') }}</span>
                <p class="text-sm text-base-content/40">© {{ date('Y') }} {{ config('app.name') }}. Scan · Order · Pay.</p>
                <div class="flex gap-5 text-sm">
                    <a href="#features" class="opacity-70 hover:opacity-100">Features</a>
                    <a href="#pricing" class="opacity-70 hover:opacity-100">Pricing</a>
                    <a href="{{ route('register') }}" class="opacity-70 hover:opacity-100">Start free</a>
                </div>
            </div>
        </footer>
    </body>
</html>
