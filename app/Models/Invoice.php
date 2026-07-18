<?php

namespace App\Models;

use App\Concerns\BelongsToRestaurant;
use App\Concerns\HasPublicUuid;
use App\Enums\InvoiceStatus;
use App\Enums\PaymentMode;
use Database\Factories\InvoiceFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

#[Fillable([
    'restaurant_id', 'session_id', 'invoice_no', 'fiscal_year', 'subtotal', 'discount',
    'service_charge', 'tax', 'tax_breakup', 'rounding', 'total', 'status', 'payment_mode',
    'coupon_id', 'gateway_order_id', 'paid_at', 'settled_by_user_id', 'pdf_path',
])]
class Invoice extends Model
{
    /** @use HasFactory<InvoiceFactory> */
    use BelongsToRestaurant, HasFactory, HasPublicUuid;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'subtotal' => 'decimal:2',
            'discount' => 'decimal:2',
            'service_charge' => 'decimal:2',
            'tax' => 'decimal:2',
            'tax_breakup' => 'array',
            'rounding' => 'decimal:2',
            'total' => 'decimal:2',
            'status' => InvoiceStatus::class,
            'payment_mode' => PaymentMode::class,
            'paid_at' => 'datetime',
        ];
    }

    /**
     * The Indian fiscal year (April–March) start year for a date, e.g. 2026 for
     * any date from Apr 2026 to Mar 2027.
     */
    public static function currentFiscalYear(): int
    {
        $now = now();

        return $now->month >= 4 ? $now->year : $now->year - 1;
    }

    public static function fiscalLabel(int $fiscalYear): string
    {
        return sprintf('%d-%02d', $fiscalYear, ($fiscalYear + 1) % 100);
    }

    /**
     * Allocate the next invoice number for a restaurant under a row lock —
     * gapless and collision-free even under concurrent settlement. Never max()+1.
     *
     * @return array{fiscal_year: int, seq: int, invoice_no: string}
     */
    public static function nextNumber(Restaurant $restaurant): array
    {
        $fiscalYear = self::currentFiscalYear();

        // Ensure the counter row exists before we lock it.
        InvoiceCounter::firstOrCreate(
            ['restaurant_id' => $restaurant->id, 'fiscal_year' => $fiscalYear],
            ['next_no' => 1],
        );

        return DB::transaction(function () use ($restaurant, $fiscalYear) {
            $counter = InvoiceCounter::where('restaurant_id', $restaurant->id)
                ->where('fiscal_year', $fiscalYear)
                ->lockForUpdate()
                ->first();

            $seq = $counter->next_no;
            $counter->update(['next_no' => $seq + 1]);

            return [
                'fiscal_year' => $fiscalYear,
                'seq' => $seq,
                'invoice_no' => sprintf('%s/%04d', self::fiscalLabel($fiscalYear), $seq),
            ];
        });
    }

    /**
     * @return BelongsTo<TableSession, $this>
     */
    public function session(): BelongsTo
    {
        return $this->belongsTo(TableSession::class, 'session_id');
    }

    /**
     * @return HasMany<Payment, $this>
     */
    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }
}
