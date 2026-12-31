<?php

declare(strict_types=1);

namespace Zloizaya\Yii2AiGateway\services;

use yii\helpers\Json;

/**
 * Расчёт стоимости запроса по ценам из каталога моделей.
 *
 * Формула: (prompt_tokens / 1e6) * price_in + (completion_tokens / 1e6) * price_out.
 * Класс чистый: не ходит в БД и не содержит захардкоженных моделей/цен.
 */
final class CostCalculator
{
    /**
     * Считает стоимость по массиву usage и массиву цен (за 1 млн токенов).
     *
     * @param array<string, mixed> $usage
     * @param array<string, mixed> $pricing
     */
    public function calculate(array $usage, array $pricing): float
    {
        $prompt = max(0, (int)($usage['prompt_tokens'] ?? $usage['input_tokens'] ?? 0));
        $completion = max(0, (int)($usage['completion_tokens'] ?? $usage['output_tokens'] ?? 0));

        [$priceIn, $priceOut] = $this->extractPrices($pricing);

        $cost = ($prompt / 1_000_000) * $priceIn + ($completion / 1_000_000) * $priceOut;

        return round($cost, 6);
    }

    /**
     * Считает стоимость по JSON из поля pricing_json.
     *
     * @param array<string, mixed> $usage
     */
    public function calculateFromJson(array $usage, ?string $pricingJson): float
    {
        return $this->calculate($usage, $this->parsePricingJson($pricingJson));
    }

    /**
     * Безопасно разбирает pricing_json.
     *
     * @return array<string, mixed>
     */
    public function parsePricingJson(?string $pricingJson): array
    {
        if ($pricingJson === null || trim($pricingJson) === '') {
            return [];
        }

        try {
            $decoded = Json::decode($pricingJson, true);
        } catch (\Throwable) {
            return [];
        }

        return is_array($decoded) ? $decoded : [];
    }

    /**
     * Извлекает цены за 1 млн токенов: [вход, выход].
     *
     * Поддерживаются разные имена полей OpenAI-совместимых каталогов.
     *
     * @param array<string, mixed> $pricing
     * @return array{0: float, 1: float}
     */
    public function extractPrices(array $pricing): array
    {
        if (is_array($pricing['pricing'] ?? null)) {
            $pricing = $pricing['pricing'];
        }

        $inKeys = [
            'price_in',
            'priceIn',
            'input_price',
            'price_input',
            'prompt_price',
            'price_prompt',
            'prompt',
            'input',
            'in',
            'prompt_tokens',
        ];
        $outKeys = [
            'price_out',
            'priceOut',
            'output_price',
            'price_output',
            'completion_price',
            'price_completion',
            'completion',
            'output',
            'out',
            'completion_tokens',
        ];

        return [
            $this->findPrice($pricing, $inKeys),
            $this->findPrice($pricing, $outKeys),
        ];
    }

    /**
     * @param array<string, mixed> $pricing
     * @param array<int, string> $keys
     */
    private function findPrice(array $pricing, array $keys): float
    {
        foreach ($keys as $key) {
            if (array_key_exists($key, $pricing)) {
                $value = $pricing[$key];
                if (is_numeric($value)) {
                    return max(0.0, (float)$value);
                }
            }
        }

        return 0.0;
    }
}
