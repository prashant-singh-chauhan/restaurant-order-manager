<?php

namespace App\Actions;

use App\Enums\AiFeature;
use App\Jobs\EstimateNutrition;
use App\Jobs\GenerateDescription;
use App\Models\MenuItem;
use App\Services\ChargeAiCredit;
use InvalidArgumentException;

/**
 * The single entry point for kicking off AI enrichment of a menu item. Checks the
 * plan's credit allowance BEFORE dispatching, so an exhausted tenant gets an
 * upgrade prompt (AiCreditsExhaustedException) instead of a job that quietly
 * no-ops.
 */
class EnrichMenuItem
{
    public function __construct(private readonly ChargeAiCredit $credits) {}

    public function handle(MenuItem $item, AiFeature $feature): void
    {
        $this->credits->ensureAvailable($item->restaurant);

        match ($feature) {
            AiFeature::EstimateNutrition => EstimateNutrition::dispatch($item),
            AiFeature::GenerateDescription => GenerateDescription::dispatch($item),
            default => throw new InvalidArgumentException("Unsupported enrichment feature: {$feature->value}"),
        };
    }
}
