<?php

declare(strict_types=1);

namespace Zloizaya\Yii2AiGateway\Tests\Components;

use Zloizaya\Yii2AiGateway\components\BalanceResult;
use Zloizaya\Yii2AiGateway\components\ChatResponse;
use PHPUnit\Framework\TestCase;

/**
 * DTO ответа чата и результата баланса.
 */
class ChatResponseTest extends TestCase
{
    public function testFromArrayParsesContentUsageAndFinishReason(): void
    {
        $response = ChatResponse::fromArray([
            'model' => 'model-1',
            'choices' => [
                [
                    'message' => ['content' => 'Привет!'],
                    'finish_reason' => 'stop',
                ],
            ],
            'usage' => [
                'prompt_tokens' => 10,
                'completion_tokens' => 5,
                'total_tokens' => 15,
            ],
        ], 'acme', 'fallback-model', 123, 1.5);

        $this->assertSame('Привет!', $response->content);
        $this->assertSame('stop', $response->finishReason);
        $this->assertSame('stop', $response->finish_reason);
        $this->assertSame('model-1', $response->model);
        $this->assertSame('acme', $response->provider);
        $this->assertSame(10, $response->getPromptTokens());
        $this->assertSame(5, $response->getCompletionTokens());
        $this->assertSame(15, $response->getTotalTokens());
        $this->assertSame(123, $response->durationMs);
        $this->assertSame(123, $response->duration_ms);
        $this->assertSame(1.5, $response->cost);
        $this->assertFalse($response->truncated);

        $array = $response->toArray();
        $this->assertSame('Привет!', $array['content']);
        $this->assertSame('stop', $array['finish_reason']);
        $this->assertSame(15, $array['usage']['total_tokens']);
    }

    public function testLengthFinishReasonSetsTruncated(): void
    {
        $response = ChatResponse::fromArray([
            'choices' => [
                [
                    'message' => ['content' => 'Обрезанный ответ'],
                    'finish_reason' => 'length',
                ],
            ],
            'usage' => ['prompt_tokens' => 1, 'completion_tokens' => 2],
        ]);

        $this->assertTrue($response->truncated);
        $this->assertSame(3, $response->getTotalTokens());
    }

    public function testContentPartsAreJoined(): void
    {
        $response = ChatResponse::fromArray([
            'choices' => [
                [
                    'message' => [
                        'content' => [
                            ['type' => 'text', 'text' => 'Часть 1'],
                            ['type' => 'text', 'text' => ' и часть 2'],
                        ],
                    ],
                ],
            ],
        ]);

        $this->assertSame('Часть 1 и часть 2', $response->content);
    }

    public function testBalanceResultRoundTrip(): void
    {
        $result = BalanceResult::success('acme', 'endpoint', 100.5, 'RUB', 'Баланс получен.');
        $this->assertTrue($result->isOk());

        $restored = BalanceResult::fromArray($result->toArray());
        $this->assertTrue($restored->isOk());
        $this->assertSame('acme', $restored->provider);
        $this->assertSame('endpoint', $restored->method);
        $this->assertSame(100.5, $restored->balance);
        $this->assertSame('RUB', $restored->currency);

        $failure = BalanceResult::failure('acme', 'chat_probe', 'insufficient_funds', 'Мало денег', 402);
        $this->assertFalse($failure->isOk());
        $this->assertSame('insufficient_funds', $failure->code);
        $this->assertSame(402, $failure->httpStatus);
    }
}
