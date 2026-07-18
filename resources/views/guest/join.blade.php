<x-layouts.guest title="Join table">
    <div class="flex min-h-[70vh] flex-col items-center justify-center gap-4 px-6 text-center">
        <div class="badge badge-primary badge-lg">{{ $table->name }}</div>
        <h1 class="font-display text-xl">This table is already seated</h1>
        <p class="text-sm opacity-70">Ask someone at the table for the 4-digit share code to join the tab.</p>

        @if ($errors->any())
            <div role="alert" class="alert alert-error max-w-xs">
                <span>{{ $errors->first() }}</span>
            </div>
        @endif

        <form method="POST" action="{{ route('guest.join.store', ['table' => $table->uuid]) }}" class="flex w-full max-w-xs flex-col gap-3">
            @csrf
            <input
                type="text"
                name="share_code"
                inputmode="numeric"
                maxlength="4"
                autocomplete="off"
                placeholder="0000"
                class="input w-full text-center font-mono text-2xl tracking-[0.5em]"
                required
                autofocus
            >
            <button type="submit" class="btn btn-primary">Join tab</button>
        </form>
    </div>
</x-layouts.guest>
