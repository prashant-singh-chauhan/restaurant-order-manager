<?php

namespace App\Jobs;

use App\Enums\AiFeature;
use App\Enums\ContentSource;
use App\Events\MenuItemEnriched;
use App\Models\MenuItem;
use App\Services\ChargeAiCredit;
use App\Services\GeminiService;
use Carbon\CarbonImmutable;
use DateTime;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Writes an appetising one-line description for a dish via Gemini, in the
 * restaurant's default locale. Never overwrites a human-authored description
 * (description_source = manual); 429s are retried with backoff.
 */
class GenerateDescription implements ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    public function __construct(public MenuItem $item)
    {
        $this->onQueue('ai');
    }

    public function retryUntil(): DateTime
    {
        return CarbonImmutable::now()->addMinutes(10)->toDateTime();
    }

    /**
     * @return array<int, int>
     */
    public function backoff(): array
    {
        return [10, 30, 60, 120];
    }

    public function handle(GeminiService $gemini, ChargeAiCredit $credits): void
    {
        $item = $this->item->fresh();

        if ($item === null || $item->description_source === ContentSource::Manual) {
            return; // humans win
        }

        $locale = $item->restaurant->default_locale ?? 'en';

        $result = $gemini->generateJson(
            "Write one appetising sentence (max 20 words) describing the dish \"{$item->translate('name')}\" for a menu.",
            [
                'type' => 'object',
                'properties' => ['description' => ['type' => 'string']],
                'required' => ['description'],
            ],
        );

        $description = $item->description ?? [];
        $description[$locale] = $result['data']['description'] ?? '';

        $item->update([
            'description' => $description,
            'description_source' => ContentSource::Ai,
        ]);

        $credits->record($item->restaurant, AiFeature::GenerateDescription, $result['model'], $result['tokens_in'], $result['tokens_out'], $item);

        MenuItemEnriched::dispatch($item, 'description');
    }
}
