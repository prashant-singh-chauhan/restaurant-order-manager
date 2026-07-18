<?php

namespace App\Models;

use App\Concerns\BelongsToRestaurant;
use App\Concerns\HasPublicUuid;
use App\Enums\LoyaltyTransactionType;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * An append-only entry in a loyalty ledger. `points` is signed (+earn / -redeem)
 * and `balance_after` snapshots the balance right after it — so the whole ledger
 * is auditable and self-verifying.
 */
#[Fillable([
    'restaurant_id', 'loyalty_account_id', 'type', 'points', 'balance_after', 'invoice_id', 'note',
])]
class LoyaltyTransaction extends Model
{
    use BelongsToRestaurant, HasPublicUuid;

    public const UPDATED_AT = null;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => LoyaltyTransactionType::class,
            'points' => 'integer',
            'balance_after' => 'integer',
            'created_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<LoyaltyAccount, $this>
     */
    public function account(): BelongsTo
    {
        return $this->belongsTo(LoyaltyAccount::class, 'loyalty_account_id');
    }
}
