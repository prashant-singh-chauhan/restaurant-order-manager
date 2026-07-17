<?php

namespace App\Services;

use App\Models\ItemAddon;
use App\Models\ItemVariant;
use App\Models\MenuCategory;
use App\Models\MenuItem;
use App\Models\Restaurant;
use Illuminate\Support\Facades\Cache;

/**
 * The single cached read model the guest menu is served from. Keyed by
 * restaurant + locale + daypart and rebuilt only when the restaurant's menu
 * version bumps (any write) — the database cache store has no tags, so a version
 * counter in the key invalidates every locale/daypart variant at once.
 *
 * Uses Cache::flexible (stale-while-revalidate): on the database cache driver a
 * naive expiry can dogpile the DB with concurrent rebuilds on every guest scan
 * (§0.5 consequence 4, sharper without Redis). Serving stale-then-refresh avoids
 * the stampede. The payload is plain arrays/scalars — never cached models — so
 * L13's serializable_classes hardening is a non-issue.
 */
class MenuService
{
    /** Fresh window then stale window, in seconds, for stale-while-revalidate. */
    private const FRESH = 300;

    private const STALE = 600;

    /**
     * @return array<string, mixed>
     */
    public function forRestaurant(Restaurant $restaurant, ?string $locale = null, ?string $daypart = null): array
    {
        $locale ??= $restaurant->default_locale;
        $key = $this->cacheKey($restaurant->id, $this->version($restaurant->id), $locale, $daypart);

        return Cache::flexible(
            $key,
            [self::FRESH, self::STALE],
            fn () => $this->build($restaurant, $locale, $daypart),
        );
    }

    /**
     * A strong ETag that changes whenever the menu version, locale, or daypart
     * changes — the guest API (Phase 4) compares it against If-None-Match for 304s.
     */
    public function etag(Restaurant $restaurant, ?string $locale = null, ?string $daypart = null): string
    {
        $locale ??= $restaurant->default_locale;

        return '"'.md5($this->cacheKey($restaurant->id, $this->version($restaurant->id), $locale, $daypart)).'"';
    }

    /**
     * Bump the menu version, invalidating every cached variant for the tenant.
     */
    public function invalidateFor(int $restaurantId): void
    {
        Cache::add($this->versionKey($restaurantId), 0);
        Cache::increment($this->versionKey($restaurantId));
    }

    public function version(int $restaurantId): int
    {
        return (int) Cache::get($this->versionKey($restaurantId), 0);
    }

    private function versionKey(int $restaurantId): string
    {
        return "menu:ver:{$restaurantId}";
    }

    private function cacheKey(int $restaurantId, int $version, string $locale, ?string $daypart): string
    {
        return "menu:{$restaurantId}:v{$version}:{$locale}:".($daypart ?? 'all');
    }

    /**
     * @return array<string, mixed>
     */
    private function build(Restaurant $restaurant, string $locale, ?string $daypart): array
    {
        $categories = MenuCategory::withoutGlobalScopes()
            ->where('restaurant_id', $restaurant->id)
            ->where('is_active', true)
            ->with([
                'items' => fn ($query) => $query->orderBy('sort_order'),
                'items.variants' => fn ($query) => $query->orderBy('sort_order'),
                'items.addons' => fn ($query) => $query->orderBy('sort_order'),
            ])
            ->orderBy('sort_order')
            ->get()
            ->filter(fn (MenuCategory $category) => $this->servesDaypart($category, $daypart))
            ->map(fn (MenuCategory $category) => [
                'uuid' => $category->uuid,
                'name' => $category->translate('name', $locale),
                'station' => $category->station->value,
                'items' => $category->items->map(fn (MenuItem $item) => [
                    'uuid' => $item->uuid,
                    'name' => $item->translate('name', $locale),
                    'description' => $item->translate('description', $locale),
                    'price' => $item->priceFor(),
                    'veg' => $item->veg_flag,
                    'image' => $item->image,
                    'calories' => $item->calories,
                    'diet_tags' => $item->diet_tags,
                    'allergens' => $item->allergens,
                    'is_available' => $item->is_available,
                    'rating_avg' => $item->rating_avg,
                    'rating_count' => $item->rating_count,
                    'variants' => $item->variants->map(fn (ItemVariant $variant) => [
                        'id' => $variant->id,
                        'name' => $variant->name,
                        'price' => $item->priceFor($variant),
                        'price_delta' => $variant->price_delta,
                    ])->all(),
                    'addons' => $item->addons->map(fn (ItemAddon $addon) => [
                        'id' => $addon->id,
                        'name' => $addon->name,
                        'price' => $addon->price,
                        'max_qty' => $addon->max_qty,
                    ])->all(),
                ])->all(),
            ])
            ->values()
            ->all();

        return [
            'restaurant' => [
                'uuid' => $restaurant->uuid,
                'name' => $restaurant->name,
                'currency' => $restaurant->currency,
                'default_locale' => $restaurant->default_locale,
            ],
            'locale' => $locale,
            'daypart' => $daypart,
            'categories' => $categories,
        ];
    }

    private function servesDaypart(MenuCategory $category, ?string $daypart): bool
    {
        if ($daypart === null) {
            return true;
        }

        $dayparts = $category->daypart;

        if (empty($dayparts)) {
            return true; // no daypart restriction → always served
        }

        return array_key_exists($daypart, $dayparts) || in_array($daypart, $dayparts, true);
    }
}
