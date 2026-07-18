<?php

namespace App\Models;

use App\Concerns\BelongsToRestaurant;
use App\Concerns\HasPublicUuid;
use App\Enums\OrderItemStatus;
use App\Enums\OrderStatus;
use App\Enums\SessionStatus;
use App\Services\TaxCalculator;
use Database\Factories\TableSessionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

#[Fillable([
    'restaurant_id', 'table_id', 'status', 'share_code',
    'guest_phone', 'guest_count', 'opened_by', 'last_activity_at', 'closed_at',
])]
class TableSession extends Model
{
    /** @use HasFactory<TableSessionFactory> */
    use BelongsToRestaurant, HasFactory, HasPublicUuid;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => SessionStatus::class,
            'last_activity_at' => 'datetime',
            'closed_at' => 'datetime',
        ];
    }

    public function isOpen(): bool
    {
        return $this->status === SessionStatus::Open;
    }

    /**
     * THE totals engine (guide Round 8): the single source feeding the guest tab,
     * the reception board, and the invoice PDF. Three implementations would
     * disagree; one cannot. All arithmetic is bcmath decimal strings — never
     * float. Rejected rounds and voided items are excluded. Tax is layered in by
     * Phase 6's TaxCalculator; it is 0 here.
     *
     * @return array{
     *     subtotal: string, discount: string, service_charge: string,
     *     tax: string, tax_breakup: array<string, mixed>, rounding: string, total: string
     * }
     */
    public function computeTotals(): array
    {
        $this->loadMissing('orders.items', 'restaurant');

        $subtotal = '0';

        foreach ($this->orders as $order) {
            if ($order->status === OrderStatus::Rejected) {
                continue;
            }

            foreach ($order->items as $item) {
                if ($item->status === OrderItemStatus::Voided) {
                    continue;
                }

                $addons = collect($item->addons ?? [])->reduce(
                    fn (string $carry, array $addon): string => bcadd(
                        $carry,
                        bcmul((string) $addon['price'], (string) ($addon['qty'] ?? 1), 2),
                        2,
                    ),
                    '0',
                );

                $lineUnit = bcadd((string) $item->unit_price, $addons, 2);
                $subtotal = bcadd($subtotal, bcmul($lineUnit, (string) $item->qty, 2), 2);
            }
        }

        $serviceChargePct = (string) ($this->restaurant->service_charge_pct ?? '0');
        $serviceCharge = bcdiv(bcmul($subtotal, $serviceChargePct, 4), '100', 2);

        // Tax + cash rounding live in one place — the TaxCalculator — so guest,
        // reception, invoice and PDF never disagree.
        return app(TaxCalculator::class)->for($this->restaurant, $subtotal, $serviceCharge);
    }

    /**
     * @return BelongsTo<Table, $this>
     */
    public function table(): BelongsTo
    {
        return $this->belongsTo(Table::class);
    }

    /**
     * @return HasMany<Order, $this>
     */
    public function orders(): HasMany
    {
        return $this->hasMany(Order::class, 'session_id');
    }

    /**
     * @return HasMany<SessionDevice, $this>
     */
    public function devices(): HasMany
    {
        return $this->hasMany(SessionDevice::class, 'session_id');
    }

    /**
     * @return HasOne<Invoice, $this>
     */
    public function invoice(): HasOne
    {
        return $this->hasOne(Invoice::class, 'session_id');
    }

    /**
     * @return HasMany<Review, $this>
     */
    public function reviews(): HasMany
    {
        return $this->hasMany(Review::class, 'session_id');
    }
}
