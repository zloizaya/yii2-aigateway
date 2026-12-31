<?php

declare(strict_types=1);

namespace Zloizaya\Yii2AiGateway\Tests\Components;

use Zloizaya\Yii2AiGateway\components\AiGatewayClient;
use Zloizaya\Yii2AiGateway\components\AiGatewayException;
use Zloizaya\Yii2AiGateway\components\provider\OpenAiCompatibleProvider;
use PHPUnit\Framework\TestCase;
use yii\helpers\Json;

/**
 * HTTP-клиент без сети: транспорт подменяется callable.
 */
class AiGatewayClientTest extends TestCase
{
    /**
     * @param array<string, mixed> $overrides
     */
    private function provider(array $overrides = []): OpenAiCompatibleProvider
    {
        return new OpenAiCompatibleProvider(array_merge([
            'name' => 'test',
            'base_url' => 'https://gateway.test/v1',
            'api_key' => 'test-secret-key',
            'supports_embeddings' => true,
        ], $overrides));
    }

    /**
     * @param array<string, mixed> $options
     */
    private function client(array $overrides = [], array $options = [], ?callable $transport = null): AiGatewayClient
    {
        return new AiGatewayClient(
            $this->provider($overrides),
            array_merge([
                'provider_name' => 'test',
                'default_max_tokens' => 777,
                'retries' => 0,
                'retry_delay_ms' => 0,
                'log_enabled' => false,
            ], $options),
            $transport
        );
    }

    public function testChatInjectsMaxTokensAndSendsHeadersAndPayload(): void
    {
        $calls = [];
        $client = $this->client([], [], function (string $method, string $url, array $headers, ?string $body) use (&$calls): array {
            $calls[] = [$method, $url, $headers, $body];

            return [
                'status' => 200,
                'json' => [
                    'choices' => [['message' => ['content' => 'ok'], 'finish_reason' => 'stop']],
                    'usage' => ['prompt_tokens' => 3, 'completion_tokens' => 2, 'total_tokens' => 5],
                ],
            ];
        });

        $result = $client->chat([
            'model' => 'demo-model',
            'messages' => [['role' => 'user', 'content' => 'Привет']],
        ]);

        $this->assertSame('ok', $result['choices'][0]['message']['content']);
        $this->assertCount(1, $calls);
        $this->assertSame('POST', $calls[0][0]);
        $this->assertSame('https://gateway.test/v1/chat/completions', $calls[0][1]);
        $this->assertSame('Bearer test-secret-key', $calls[0][2]['Authorization']);
        $payload = Json::decode((string)$calls[0][3], true);
        $this->assertSame(777, $payload['max_tokens']);
        $this->assertSame('demo-model', $payload['model']);
    }

    public function testChatPreservesExplicitMaxTokens(): void
    {
        $captured = null;
        $client = $this->client([], [], function (string $method, string $url, array $headers, ?string $body) use (&$captured): array {
            $captured = Json::decode((string)$body, true);

            return ['status' => 200, 'json' => ['choices' => [['message' => ['content' => 'ok']]]]];
        });

        $client->chat([
            'model' => 'demo-model',
            'messages' => [['role' => 'user', 'content' => 'x']],
            'max_tokens' => 12,
        ]);

        $this->assertSame(12, $captured['max_tokens']);
    }

    public function testHttpErrorNormalizedByProvider(): void
    {
        $client = $this->client([], [], static fn (): array => [
            'status' => 402,
            'json' => ['error' => ['message' => 'Insufficient balance', 'code' => 'insufficient_funds']],
        ]);

        try {
            $client->chat(['model' => 'demo-model', 'messages' => [['role' => 'user', 'content' => 'x']]]);
            $this->fail('Ожидалось исключение.');
        } catch (AiGatewayException $e) {
            $this->assertSame(AiGatewayException::CODE_INSUFFICIENT_FUNDS, $e->getErrorCode());
            $this->assertSame(402, $e->getHttpStatus());
            $this->assertSame('test', $e->getProvider());
            $this->assertStringContainsString('Insufficient balance', $e->getMessage());
        }
    }

    public function testNetworkErrorWrappedAndRedactedAndRetried(): void
    {
        $attempts = 0;
        $client = $this->client([], ['retries' => 1], static function () use (&$attempts): array {
            $attempts++;
            throw new \RuntimeException('Connection failed for key test-secret-key');
        });

        try {
            $client->chat(['model' => 'demo-model', 'messages' => [['role' => 'user', 'content' => 'x']]]);
            $this->fail('Ожидалось исключение сети.');
        } catch (AiGatewayException $e) {
            $this->assertSame(AiGatewayException::CODE_NETWORK_ERROR, $e->getErrorCode());
            $this->assertSame(0, $e->getHttpStatus());
            $this->assertStringNotContainsString('test-secret-key', $e->getMessage());
            $this->assertStringNotContainsString('test-secret-key', json_encode($e->getDetails(), JSON_UNESCAPED_UNICODE));
        }
        $this->assertSame(2, $attempts);
    }

    public function testRetriesOnServerError(): void
    {
        $attempts = 0;
        $client = $this->client([], ['retries' => 1], static function () use (&$attempts): array {
            $attempts++;
            if ($attempts === 1) {
                return ['status' => 500, 'json' => ['error' => ['message' => 'Internal error']]];
            }

            return ['status' => 200, 'json' => ['choices' => [['message' => ['content' => 'after retry']]]]];
        });

        $result = $client->chat(['model' => 'demo-model', 'messages' => [['role' => 'user', 'content' => 'x']]]);

        $this->assertSame(2, $attempts);
        $this->assertSame('after retry', $result['choices'][0]['message']['content']);
    }

    public function testModelsCallsModelsEndpoint(): void
    {
        $capturedUrl = '';
        $capturedMethod = '';
        $client = $this->client([], [], function (string $method, string $url) use (&$capturedUrl, &$capturedMethod): array {
            $capturedUrl = $url;
            $capturedMethod = $method;

            return ['status' => 200, 'json' => ['data' => [['id' => 'm1']]]];
        });

        $result = $client->models();

        $this->assertSame('GET', $capturedMethod);
        $this->assertSame('https://gateway.test/v1/models', $capturedUrl);
        $this->assertSame('m1', $result['data'][0]['id']);
    }

    public function testEmbeddingsSuccessAndExplicitUnsupported(): void
    {
        $capturedUrl = '';
        $capturedBody = null;
        $client = $this->client([], [], function (string $method, string $url, array $headers, ?string $body) use (&$capturedUrl, &$capturedBody): array {
            $capturedUrl = $url;
            $capturedBody = Json::decode((string)$body, true);

            return ['status' => 200, 'json' => ['data' => [['embedding' => [0.1, 0.2]]]]];
        });

        $result = $client->embeddings(['model' => 'emb-model', 'input' => 'text']);
        $this->assertSame('https://gateway.test/v1/embeddings', $capturedUrl);
        $this->assertSame('emb-model', $capturedBody['model']);
        $this->assertSame([0.1, 0.2], $result['data'][0]['embedding']);

        $calls = 0;
        $unsupported = $this->client(['supports_embeddings' => false], [], static function () use (&$calls): array {
            $calls++;

            return ['status' => 200, 'json' => []];
        });
        try {
            $unsupported->embeddings(['model' => 'emb-model', 'input' => 'text']);
            $this->fail('Ожидалось исключение.');
        } catch (AiGatewayException $e) {
            $this->assertSame(AiGatewayException::CODE_EMBEDDINGS_NOT_SUPPORTED, $e->getErrorCode());
        }
        $this->assertSame(0, $calls);
    }

    public function testMissingApiKeyThrowsNotConfiguredWithoutCall(): void
    {
        $calls = 0;
        $client = $this->client(['api_key' => ''], [], static function () use (&$calls): array {
            $calls++;

            return ['status' => 200, 'json' => []];
        });

        try {
            $client->chat(['model' => 'demo-model', 'messages' => [['role' => 'user', 'content' => 'x']]]);
            $this->fail('Ожидалось исключение конфигурации.');
        } catch (AiGatewayException $e) {
            $this->assertSame(AiGatewayException::CODE_NOT_CONFIGURED, $e->getErrorCode());
        }
        $this->assertSame(0, $calls);
    }

    public function testInvalidJsonResponseThrows(): void
    {
        $client = $this->client([], [], static fn (): array => ['status' => 200, 'body' => 'not a json']);

        try {
            $client->models();
            $this->fail('Ожидалось исключение.');
        } catch (AiGatewayException $e) {
            $this->assertSame(AiGatewayException::CODE_INVALID_RESPONSE, $e->getErrorCode());
        }
    }

    public function testCheckBalanceUsesDedicatedEndpoint(): void
    {
        $capturedUrl = '';
        $capturedMethod = '';
        $client = $this->client(
            ['balance_path' => '/balance'],
            [],
            function (string $method, string $url) use (&$capturedUrl, &$capturedMethod): array {
                $capturedUrl = $url;
                $capturedMethod = $method;

                return ['status' => 200, 'json' => ['balance' => 123.45, 'currency' => 'RUB']];
            }
        );

        $result = $client->checkBalance();

        $this->assertTrue($result->ok);
        $this->assertSame('endpoint', $result->method);
        $this->assertSame(123.45, $result->balance);
        $this->assertSame('RUB', $result->currency);
        $this->assertSame('GET', $capturedMethod);
        $this->assertSame('https://gateway.test/v1/balance', $capturedUrl);
    }

    public function testCheckBalanceFallsBackToChatProbe(): void
    {
        $capturedBody = null;
        $client = $this->client(
            [],
            ['default_model' => 'demo-model'],
            function (string $method, string $url, array $headers, ?string $body) use (&$capturedBody): array {
                $capturedBody = Json::decode((string)$body, true);

                return [
                    'status' => 200,
                    'json' => [
                        'choices' => [['message' => ['content' => 'pong'], 'finish_reason' => 'length']],
                        'usage' => ['prompt_tokens' => 1, 'completion_tokens' => 1, 'total_tokens' => 2],
                    ],
                ];
            }
        );

        $result = $client->checkBalance();

        $this->assertTrue($result->ok);
        $this->assertSame('chat_probe', $result->method);
        $this->assertSame('demo-model', $capturedBody['model']);
        $this->assertSame(1, $capturedBody['max_tokens']);
    }

    public function testCheckBalanceProbeHandlesInsufficientFunds(): void
    {
        $client = $this->client(
            [],
            ['default_model' => 'demo-model'],
            static fn (): array => [
                'status' => 402,
                'json' => ['error' => ['message' => 'Insufficient funds', 'code' => 'insufficient_funds']],
            ]
        );

        $result = $client->checkBalance();

        $this->assertFalse($result->ok);
        $this->assertSame('chat_probe', $result->method);
        $this->assertSame(AiGatewayException::CODE_INSUFFICIENT_FUNDS, $result->code);
        $this->assertSame(402, $result->httpStatus);
        $this->assertStringContainsString('Insufficient funds', $result->message);
    }

    public function testCheckBalanceProbeWithoutModelReturnsUnavailable(): void
    {
        $calls = 0;
        $client = $this->client([], [], static function () use (&$calls): array {
            $calls++;

            return ['status' => 200, 'json' => []];
        });

        $result = $client->checkBalance();

        $this->assertFalse($result->ok);
        $this->assertSame(AiGatewayException::CODE_BALANCE_UNAVAILABLE, $result->code);
        $this->assertSame(0, $calls);
    }
}
