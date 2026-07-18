<?php

namespace App\Enums;

/**
 * The metered AI features (spec §3.18). Each maps to a queued job and a row in
 * `ai_usage_logs`, so monthly usage can be totalled per feature against the plan.
 */
enum AiFeature: string
{
    case EstimateNutrition = 'estimate_nutrition';
    case GenerateDescription = 'generate_description';
    case TranslateMenu = 'translate_menu';
    case AnalyzeSentiment = 'analyze_sentiment';
    case GenerateReplyDraft = 'generate_reply_draft';
    case WeeklyInsight = 'weekly_insight';
    case MenuAssistant = 'menu_assistant';
    case Upsell = 'upsell';
}
