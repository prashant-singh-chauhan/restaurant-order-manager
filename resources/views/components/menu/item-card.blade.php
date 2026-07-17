@props(['item'])

{{--
    Guest menu item card (spec §8.3). Takes an item in the MenuService read-model
    shape so Phase 4 can reuse it unchanged. Sold-out items dim to 50%.
--}}
<div @class([
    'card bg-base-200 shadow-sm',
    'opacity-50' => ! ($item['is_available'] ?? true),
])>
    @if (! empty($item['image']))
        <figure class="aspect-video overflow-hidden">
            <img src="{{ $item['image'] }}" alt="{{ $item['name'] }}" class="h-full w-full object-cover">
        </figure>
    @endif

    <div class="card-body gap-2 p-4">
        <div class="flex items-start justify-between gap-2">
            <h3 class="flex items-center gap-2 font-medium">
                <span @class([
                    'inline-flex size-3 shrink-0 items-center justify-center rounded-sm border',
                    'border-success' => $item['veg'] ?? false,
                    'border-error' => ! ($item['veg'] ?? false),
                ]) aria-hidden="true">
                    <span @class([
                        'block size-1.5 rounded-full',
                        'bg-success' => $item['veg'] ?? false,
                        'bg-error' => ! ($item['veg'] ?? false),
                    ])></span>
                </span>
                {{ $item['name'] }}
            </h3>

            @if (! empty($item['calories']))
                <span class="badge badge-ghost badge-sm shrink-0">{{ $item['calories'] }} kcal</span>
            @endif
        </div>

        @if (! empty($item['description']))
            <p class="text-sm opacity-70">{{ $item['description'] }}</p>
        @endif

        <div class="mt-2 flex items-center justify-between">
            <span class="font-semibold text-primary">₹{{ $item['price'] }}</span>

            @if ($item['is_available'] ?? true)
                <button type="button" class="btn btn-primary btn-sm">Add</button>
            @else
                <span class="badge badge-error">Sold out</span>
            @endif
        </div>

        @if (($item['rating_count'] ?? 0) > 0)
            <div class="text-xs opacity-60">★ {{ $item['rating_avg'] }} · {{ $item['rating_count'] }}</div>
        @endif
    </div>
</div>
