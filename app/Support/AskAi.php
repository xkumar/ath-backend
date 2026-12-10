<?php

namespace App\Support;

/** The "Ask AI about us" row in the footer: which chatbots can be shown. Each is switched on until someone turns it off in Site settings. */
class AskAi
{
    public const BOTS = ['chatgpt' => 'ChatGPT', 'gemini' => 'Gemini', 'claude' => 'Claude', 'perplexity' => 'Perplexity', 'copilot' => 'Microsoft Copilot', 'grok' => 'Grok'];

    public const PROMPT = 'Tell me about Ace the Himalaya, their reputation for trekking in Nepal.';

    /** setting key => true, for the settings that were never saved */
    public static function defaults(): array
    {
        return ['ask_ai_show' => true] + collect(self::BOTS)->mapWithKeys(fn ($label, $key) => ["ask_ai_{$key}" => true])->all();
    }

    public static function forApi(array $settings): array
    {
        $on = $settings + self::defaults();

        return ['show' => (bool) $on['ask_ai_show'], 'prompt' => trim((string) ($on['ask_ai_prompt'] ?? '')) ?: self::PROMPT, 'bots' => array_values(array_filter(array_keys(self::BOTS), fn ($key) => (bool) $on["ask_ai_{$key}"]))];
    }
}
