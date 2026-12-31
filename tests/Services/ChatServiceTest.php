<?php

declare(strict_types=1);

namespace Zloizaya\Yii2AiGateway\Tests\Services;

use Zloizaya\Yii2AiGateway\components\AiGatewayException;
use Zloizaya\Yii2AiGateway\components\provider\ProviderRegistry;
use Zloizaya\Yii2AiGateway\services\ChatService;
use PHPUnit\Framework\TestCase;
use yii\helpers\Json;

/**
 * Сервис чата без БД и сети: транспорт, лог и цены подменяются callable.
 */
class ChatServiceTest extends TestCase
{
    private function registry(): ProviderRegistry
    {
        return new ProviderRegistry([
            'default_provider' => 'alpha',
            'providers' => [
                'alpha' => [
                    'name' => 'alpha',
                    'base_url' => 'https://alpha.test/v1',
                    'api_key' => '',
                    'enabled' => true,
                ],
            ],
        ], ['AIGATEWAY_ALPHA_API_KEY' => 'test-key'], []);
    }

    public function testChatBuildsSystemAndUserMessagesAndLogsUsageCost(): void
    {
        $captured = null;
        $transport = function (string $method, string $url, array $headers, ?string $body) use (&$captured): array {
            $captured = Json::decode((string)$body, true);

            return [
                'status' => 200,
                'json' => [
                    'model' => 'm1',
                    'choices' => [
                        ['message' => ['content' => 'Ответ модели'], 'finish_reason' => 'stop'],
                    ],
                    'usage' => [
                        'prompt_tokens' => 1_000_000,
                        'completion_tokens' => 500_000,
                        'total_tokens' => 1_500_000,
                    ],
                ],
            ];
        };

        $logData = null;
        $service = new ChatService(
            $this->registry(),
            [
                'default_max_tokens' => 256,
                'default_temperature' => 0.3,
                'retry_delay_ms' => 0,
                'log_enabled' => false,
            ],
            $transport,
            static function (array $data) use (&$logData): void {
                $logData = $data;
            },
            static fn (): string => '{"price_in":100,"price_out":200}'
        );

        $response = $service->chat([
            'model' => 'm1',
            'prompt' => 'Привет',
            'system_prompt' => 'Ты ассистент',
        ]);

        $this->assertSame('Ответ модели', $response->content);
        $this->assertSame('alpha', $response->provider);
        $this->assertSame(200.0, $response->cost);
        $this->assertFalse($response->truncated);

        $this->assertIsArray($captured);
        $this->assertSame(256, $captured['max_tokens']);
        $this->assertSame(0.3, $captured['temperature']);
        $this->assertSame('system', $captured['messages'][0]['role']);
        $this->assertSame('Ты ассистент', $captured['messages'][0]['content']);
        $this->assertSame('user', $captured['messages'][1]['role']);
        $this->assertSame('Привет', $captured['messages'][1]['content']);

        $this->assertIsArray($logData);
        $this->assertSame('alpha', $logData['provider']);
        $this->assertSame('m1', $logData['model']);
        $this->assertSame(1_000_000, $logData['prompt_tokens']);
        $this->assertSame(500_000, $logData['completion_tokens']);
        $this->assertSame(1_500_000, $logData['total_tokens']);
        $this->assertSame(200.0, $logData['cost_rub']);
        $this->assertSame('stop', $logData['finish_reason']);
        $this->assertSame('success', $logData['status']);
        $this->assertNull($logData['system_prompt_id']);
        $this->assertArrayHasKey('duration_ms', $logData);
    }

    public function testExtraOptionsAndTruncatedFlag(): void
    {
        $captured = null;
        $service = new ChatService(
            $this->registry(),
            ['default_max_tokens' => 100, 'retry_delay_ms' => 0, 'log_enabled' => false],
            function (string $method, string $url, array $headers, ?string $body) use (&$captured): array {
                $captured = Json::decode((string)$body, true);

                return [
                    'status' => 200,
                    'json' => [
                        'choices' => [
                            ['message' => ['content' => 'long answer'], 'finish_reason' => 'length'],
                        ],
                        'usage' => ['prompt_tokens' => 1, 'completion_tokens' => 100, 'total_tokens' => 101],
                    ],
                ];
            },
            static function (): void {
            },
            static fn (): ?string => null
        );

        $response = $service->chat([
            'model' => 'm1',
            'prompt' => 'Напиши много',
            'messages' => [['role' => 'assistant', 'content' => 'история']],
            'max_tokens' => 100,
            'temperature' => 0.9,
            'top_p' => 0.8,
            'options' => ['presence_penalty' => 0.1],
        ]);

        $this->assertTrue($response->truncated);
        $this->assertSame('length', $response->finishReason);
        $this->assertSame(100, $captured['max_tokens']);
        $this->assertSame(0.9, $captured['temperature']);
        $this->assertSame(0.8, $captured['top_p']);
        $this->assertSame(0.1, $captured['presence_penalty']);
        $this->assertSame('assistant', $captured['messages'][0]['role']);
        $this->assertSame('user', $captured['messages'][1]['role']);
    }

    public function testErrorIsLoggedAndRethrown(): void
    {
        $logData = null;
        $service = new ChatService(
            $this->registry(),
            ['default_max_tokens' => 50, 'retry_delay_ms' => 0, 'log_enabled' => false],
            static fn (): array => [
                'status' => 429,
                'json' => ['error' => ['message' => 'Rate limit', 'code' => 'rate_limit_exceeded']],
            ],
            static function (array $data) use (&$logData): void {
                $logData = $data;
            },
            static fn (): ?string => null
        );

        try {
            $service->chat(['model' => 'm1', 'prompt' => 'Привет']);
            $this->fail('Ожидалось исключение.');
        } catch (AiGatewayException $e) {
            $this->assertSame(AiGatewayException::CODE_RATE_LIMIT_EXCEEDED, $e->getErrorCode());
        }

        $this->assertIsArray($logData);
        $this->assertSame('error', $logData['status']);
        $this->assertSame('rate_limit_exceeded', $logData['error_code']);
        $this->assertSame(0, $logData['total_tokens']);
        $this->assertSame(0.0, $logData['cost_rub']);
    }

    public function testMissingMessagesThrowsInvalidRequest(): void
    {
        $calls = 0;
        $logged = 0;
        $service = new ChatService(
            $this->registry(),
            ['retry_delay_ms' => 0, 'log_enabled' => false],
            static function () use (&$calls): array {
                $calls++;

                return ['status' => 200, 'json' => []];
            },
            static function () use (&$logged): void {
                $logged++;
            }
        );

        try {
            $service->chat(['model' => 'm1']);
            $this->fail('Ожидалось исключение.');
        } catch (AiGatewayException $e) {
            $this->assertSame(AiGatewayException::CODE_INVALID_REQUEST, $e->getErrorCode());
        }
        $this->assertSame(0, $calls);
        $this->assertSame(0, $logged);
    }
}
