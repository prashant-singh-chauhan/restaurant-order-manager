<?php

namespace App\Actions;

use App\Enums\OrderItemStatus;
use App\Enums\OrderStatus;
use App\Enums\PlacedByType;
use App\Events\OrderRoundPlaced;
use App\Models\ItemAddon;
use App\Models\ItemVariant;
use App\Models\MenuItem;
use App\Models\Order;
use App\Models\TableSession;
use App\Services\StockService;
use App\Services\SubscriptionGate;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Places an order round into a session. This is where a security mistake becomes
 * a data breach, so every trust boundary is enforced here:
 *
 *  - items are re-resolved against the SESSION'S OWN restaurant menu, available
 *    only — an item from another tenant, or a sold-out one, is rejected;
 *  - prices are read SERVER-SIDE from the database — any price in the request is
 *    ignored entirely;
 *  - round_no is assigned under a row lock so concurrent rounds never collide;
 *  - the (session_id, idempotency_key) unique constraint makes a double-tap safe.
 *
 * @phpstan-type OrderLine array{item_uuid: string, qty?: int, variant_id?: int|null, addon_ids?: array<int>, notes?: string|null}
 */
class PlaceOrderRoundAction
{
    /**
     * @param  array<int, array<string, mixed>>  $items
     */
    public function handle(
        TableSession $session,
        array $items,
        string $idempotencyKey,
        PlacedByType $placedByType = PlacedByType::Guest,
        ?int $placedById = null,
        ?string $notes = null,
    ): Order {
        // Fast path: an identical request already landed → return the same order.
        $existing = Order::where('session_id', $session->id)
            ->where('idempotency_key', $idempotencyKey)
            ->first();

        if ($existing) {
            return $existing->load('items');
        }

        // A lapsed subscription (past_due / canceled) locks new activity. Replays
        // above still return, so an in-flight order is never orphaned by a lock.
        app(SubscriptionGate::class)->ensureOperational($session->restaurant);

        // New rounds are only accepted while the tab is open (blocks ordering
        // after the bill is requested or the session is closed).
        if (! $session->isOpen()) {
            throw ValidationException::withMessages([
                'session' => __('This tab is no longer open for orders.'),
            ]);
        }

        try {
            $order = DB::transaction(function () use ($session, $items, $idempotencyKey, $placedByType, $placedById, $notes) {
                // Lock the session row so two rounds can't claim the same round_no.
                $locked = TableSession::whereKey($session->id)->lockForUpdate()->firstOrFail();
                $roundNo = (int) $locked->orders()->max('round_no') + 1;

                $order = Order::create([
                    'restaurant_id' => $session->restaurant_id,
                    'session_id' => $session->id,
                    'round_no' => $roundNo,
                    'status' => OrderStatus::Placed,
                    'placed_by_type' => $placedByType,
                    'placed_by_id' => $placedById,
                    'notes' => $notes,
                    'idempotency_key' => $idempotencyKey,
                    'subtotal' => '0',
                ]);

                $subtotal = '0';

                foreach ($items as $line) {
                    $menuItem = MenuItem::withoutGlobalScopes()
                        ->with('category')
                        ->where('restaurant_id', $session->restaurant_id)
                        ->where('uuid', $line['item_uuid'] ?? '')
                        ->where('is_available', true)
                        ->first();

                    if (! $menuItem) {
                        throw ValidationException::withMessages([
                            'items' => __('An item is no longer available or is not on this menu.'),
                        ]);
                    }

                    $variant = null;
                    if (! empty($line['variant_id'])) {
                        $variant = ItemVariant::withoutGlobalScopes()
                            ->where('restaurant_id', $session->restaurant_id)
                            ->where('item_id', $menuItem->id)
                            ->find($line['variant_id']);

                        if (! $variant) {
                            throw ValidationException::withMessages(['items' => __('Invalid option selected.')]);
                        }
                    }

                    // Server-side price — the request never gets a vote.
                    $unitPrice = $menuItem->priceFor($variant);

                    $addonSnapshot = [];
                    $addonsPerUnit = '0';
                    foreach ($line['addon_ids'] ?? [] as $addonId) {
                        $addon = ItemAddon::withoutGlobalScopes()
                            ->where('restaurant_id', $session->restaurant_id)
                            ->where('item_id', $menuItem->id)
                            ->find($addonId);

                        if (! $addon) {
                            throw ValidationException::withMessages(['items' => __('Invalid add-on selected.')]);
                        }

                        $addonSnapshot[] = ['name' => $addon->name, 'price' => (string) $addon->price, 'qty' => 1];
                        $addonsPerUnit = bcadd($addonsPerUnit, (string) $addon->price, 2);
                    }

                    $qty = max(1, (int) ($line['qty'] ?? 1));
                    $lineTotal = bcmul(bcadd($unitPrice, $addonsPerUnit, 2), (string) $qty, 2);
                    $subtotal = bcadd($subtotal, $lineTotal, 2);

                    $order->items()->create([
                        'restaurant_id' => $session->restaurant_id,
                        'item_id' => $menuItem->id,
                        'variant_id' => $variant?->id,
                        'item_name_snapshot' => $menuItem->translate('name') ?? 'Item',
                        'unit_price' => $unitPrice, // base + variant; add-ons live in the json
                        'qty' => $qty,
                        'addons' => $addonSnapshot ?: null,
                        'notes' => $line['notes'] ?? null,
                        'status' => OrderItemStatus::Placed,
                        'station' => $menuItem->category->station->value,
                    ]);

                    // Draw down countable stock — auto sold-out at zero (no-op if untracked).
                    app(StockService::class)->consume($menuItem, $qty);
                }

                $order->update(['subtotal' => $subtotal]);
                $locked->update(['last_activity_at' => now()]);

                return $order->load('items');
            });
        } catch (QueryException $e) {
            // Lost an idempotency race — the unique constraint fired. Return the winner.
            $winner = Order::where('session_id', $session->id)
                ->where('idempotency_key', $idempotencyKey)
                ->first();

            if ($winner) {
                return $winner->load('items');
            }

            throw $e;
        }

        // Only a genuinely new round rings the bell — replays above return early.
        OrderRoundPlaced::dispatch($order);

        return $order;
    }
}
