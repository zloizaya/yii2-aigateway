<?php

declare(strict_types=1);

namespace Zloizaya\Yii2AiGateway\components;

/**
 * Нормализованный ответ чата OpenAI-совместимого провайдера.
 */
final class ChatResponse
{
    /** @var array{prompt_tokens: int, completion_tokens: int, total_tokens: int} */
    public array $usage;

    /**
     * @param array<string, mixed> $usage
     * @param array<string, mixed> $raw
     */
    public function __construct(
        public readonly string $content,
        array $usage = [],
        public readonly ?string $finishReason = null,
        public readonly ?string $model = null,
        public readonly ?string $provider = null,
        public readonly float $cost = 0.0,
        public readonly bool $truncated = false,
        public readonly int $durationMs = 0,
        public readonly array $raw = []
    ) {
        $prompt = (int)($usage['prompt_tokens'] ?? $usage['input_tokens'] ?? 0);
        $completion = (int)($usage['completion_tokens'] ?? $usage['output_tokens'] ?? 0);
        $total = (int)($usage['total_tokens'] ?? ($prompt + $completion));
        $this->usage = [
            'prompt_tokens' => max(0, $prompt),
            'completion_tokens' => max(0, $completion),
            'total_tokens' => max(0, $total),
        ];
    }

    /**
     * Разбирает ответ API в DTO.
     *
     * @param array<string, mixed> $data
     */
    public static function fromArray(
        array $data,
        string $provider = '',
        string $model = '',
        int $durationMs = 0,
        float $cost = 0.0
    ): self {
        $choice = is_array($data['choices'][0] ?? null) ? $data['choices'][0] : [];
        $message = is_array($choice['message'] ?? null) ? $choice['message'] : [];
        $content = self::extractContent($message['content'] ?? ($choice['text'] ?? ''));

        $usage = is_array($data['usage'] ?? null) ? $data['usage'] : [];
        $finishReason = isset($choice['finish_reason']) && is_scalar($choice['finish_reason'])
            ? (string)$choice['finish_reason']
            : null;
        $responseModel = isset($data['model']) && is_string($data['model']) && $data['model'] !== ''
            ? $data['model']
            : ($model !== '' ? $model : null);
        $truncated = $finishReason === 'length' || $finishReason === 'max_tokens';

        return new self(
            $content,
            $usage,
            $finishReason,
            $responseModel,
            $provider !== '' ? $provider : null,
            $cost,
            $truncated,
            $durationMs,
            $data
        );
    }

    public function getContent(): string
    {
        return $this->content;
    }

    /**
     * @return array{prompt_tokens: int, completion_tokens: int, total_tokens: int}
     */
    public function getUsage(): array
    {
        return $this->usage;
    }

    public function getFinishReason(): ?string
    {
        return $this->finishReason;
    }

    public function getCost(): float
    {
        return $this->cost;
    }

    public function getPromptTokens(): int
    {
        return $this->usage['prompt_tokens'];
    }

    public function getCompletionTokens(): int
    {
        return $this->usage['completion_tokens'];
    }

    public function getTotalTokens(): int
    {
        return $this->usage['total_tokens'];
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'content' => $this->content,
            'usage' => $this->usage,
            'finish_reason' => $this->finishReason,
            'model' => $this->model,
            'provider' => $this->provider,
            'cost' => $this->cost,
            'truncated' => $this->truncated,
            'duration_ms' => $this->durationMs,
        ];
    }

    /**
     * Псевдонимы в snake_case для совместимости с полями API.
     */
    public function __get(string $name): mixed
    {
        return match ($name) {
            'finish_reason' => $this->finishReason,
            'duration_ms' => $this->durationMs,
            default => throw new \yii\base\UnknownPropertyException('Неизвестное свойство: ' . $name),
        };
    }

    public function __isset(string $name): bool
    {
        return in_array($name, ['finish_reason', 'duration_ms'], true);
    }

    /**
     * @param mixed $content
     */
    private static function extractContent(mixed $content): string
    {
        if (is_string($content)) {
            return $content;
        }

        if (is_array($content)) {
            $parts = [];
            foreach ($content as $part) {
                if (is_string($part)) {
                    $parts[] = $part;
                    continue;
                }
                if (is_array($part) && isset($part['text']) && is_scalar($part['text'])) {
                    $parts[] = (string)$part['text'];
                }
            }

            return implode('', $parts);
        }

        return '';
    }
}
