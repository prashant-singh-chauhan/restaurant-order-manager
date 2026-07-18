<?php

namespace App\Models;

use App\Concerns\BelongsToRestaurant;
use App\Enums\AiFeature;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * A metered AI call. One row per Gemini invocation — the ledger monthly credit
 * usage is totalled from (see ChargeAiCredit). Append-only, so no updated_at.
 */
#[Fillable([
    'restaurant_id', 'feature', 'model', 'tokens_in', 'tokens_out',
    'credits_charged', 'subject_type', 'subject_id',
])]
class AiUsageLog extends Model
{
    use BelongsToRestaurant;

    public const UPDATED_AT = null;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'feature' => AiFeature::class,
            'created_at' => 'datetime',
        ];
    }

    /**
     * @return MorphTo<Model, $this>
     */
    public function subject(): MorphTo
    {
        return $this->morphTo();
    }
}
