<x-layouts.staff title="Privacy" heading="Guest Privacy (DPDP/GDPR)">
    <x-slot:nav>
        @include('partials.staff-nav')
    </x-slot:nav>

    <div class="max-w-xl">
        @if (session('status'))
            <div class="alert alert-success mb-4">{{ session('status') }}</div>
        @endif

        <div class="card bg-base-200">
            <div class="card-body gap-4">
                <p class="text-sm opacity-70">
                    Look up a guest by phone to export everything held about them, or to erase their
                    personal data. Erasing anonymises visits, reviews and loyalty — <strong>invoices are
                    kept</strong> as required financial records.
                </p>

                <label class="flex flex-col gap-1">
                    <span class="text-sm font-medium">Guest phone</span>
                    <input form="privacy-export" type="text" name="phone" value="{{ old('phone') }}" required
                        placeholder="98XXXXXXXX" class="input input-bordered w-full">
                    @error('phone')<span class="text-xs text-error">{{ $message }}</span>@enderror
                </label>

                <div class="flex flex-wrap gap-2">
                    <form id="privacy-export" method="POST" action="{{ route('privacy.export') }}">
                        @csrf
                        <button class="btn btn-primary btn-sm">Export data (JSON)</button>
                    </form>

                    <form method="POST" action="{{ route('privacy.forget') }}"
                        onsubmit="return confirm('Erase this guest\'s personal data? Invoices are kept. This cannot be undone.')">
                        @csrf
                        <input type="hidden" name="phone" x-bind:value="document.querySelector('[name=phone]')?.value">
                        <button class="btn btn-error btn-outline btn-sm"
                            onclick="this.form.phone.value=document.querySelector('#privacy-export [name=phone]').value">
                            Erase guest
                        </button>
                    </form>
                </div>
            </div>
        </div>
    </div>
</x-layouts.staff>
