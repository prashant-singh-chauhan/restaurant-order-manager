<x-layouts.guest :title="$session->table->name">
    <div class="flex flex-col gap-4 px-4 pt-6">
        <div class="flex items-center justify-between">
            <div>
                <div class="font-display text-xl">{{ $session->restaurant->name }}</div>
                <div class="text-sm opacity-70">{{ $session->table->name }}</div>
            </div>
            <div class="text-right">
                <div class="text-xs opacity-60">Share code</div>
                <div class="font-mono text-lg tracking-widest text-primary">{{ $session->share_code }}</div>
            </div>
        </div>

        <div class="alert alert-info text-sm">
            Share the code above so others at your table can order into the same tab.
        </div>

        <div class="rounded-box bg-base-200 p-8 text-center opacity-70">
            The menu and your running tab arrive in the next slice.
        </div>
    </div>
</x-layouts.guest>
