<?php

namespace App\Services;

use App\Enums\AiFeature;
use App\Models\Restaurant;

/**
 * The guest menu assistant. Grounded STRICTLY in the tenant's own menu — the only
 * menu ever put in the prompt is the session restaurant's, so it is structurally
 * incapable of leaking another tenant's items. The model is told to refuse
 * anything off-menu (on_topic = false). Every call is metered and audited.
 */
class MenuAssistant
{
    public function __construct(
        private readonly GeminiService $gemini,
        private readonly MenuService $menu,
        private readonly ChargeAiCredit $credits,
    ) {}

    /**
     * @return array{answer: string, on_topic: bool, recommendations: array<int, string>}
     */
    public function ask(Restaurant $restaurant, string $question): array
    {
        $this->credits->ensureAvailable($restaurant);

        $grounding = json_encode($this->groundingMenu($restaurant));

        $result = $this->gemini->generateJson(
            "You are the menu assistant for \"{$restaurant->name}\". Answer the guest's question using "
                .'ONLY the menu below. If the question is not about this menu (off-topic, another '
                .'restaurant, general chit-chat), set on_topic to false and politely decline. Never '
                ."invent dishes.\n\nMENU (JSON):\n{$grounding}\n\nQUESTION: {$question}",
            [
                'type' => 'object',
                'properties' => [
                    'answer' => ['type' => 'string'],
                    'on_topic' => ['type' => 'boolean'],
                    'recommendations' => ['type' => 'array', 'items' => ['type' => 'string']],
                ],
                'required' => ['answer', 'on_topic'],
            ],
        );

        $this->credits->record($restaurant, AiFeature::MenuAssistant, $result['model'], $result['tokens_in'], $result['tokens_out'], $restaurant);

        return [
            'answer' => (string) ($result['data']['answer'] ?? ''),
            'on_topic' => (bool) ($result['data']['on_topic'] ?? false),
            'recommendations' => array_values((array) ($result['data']['recommendations'] ?? [])),
        ];
    }

    /**
     * A slim, name/price-only view of the tenant's menu for grounding.
     *
     * @return array<int, array<string, mixed>>
     */
    private function groundingMenu(Restaurant $restaurant): array
    {
        $menu = $this->menu->forRestaurant($restaurant);

        return collect($menu['categories'] ?? [])->map(fn (array $category): array => [
            'category' => $category['name'],
            'items' => collect($category['items'])->map(fn (array $item): array => [
                'name' => $item['name'],
                'price' => $item['price'],
                'veg' => $item['veg'],
                'description' => $item['description'],
            ])->all(),
        ])->all();
    }
}
