<?php

declare(strict_types=1);

namespace Zloizaya\Yii2AiGateway\Tests\Components;

use Zloizaya\Yii2AiGateway\components\AiGatewayException;
use Zloizaya\Yii2AiGateway\components\provider\OpenAiCompatibleProvider;
use PHPUnit\Framework\TestCase;

/**
 * OpenAI-совместимый провайдер: пути, заголовки и нормализация ошибок.
 */
class OpenAiCompatibleProviderTest extends TestCase
{
    public function testBuildsStandardEndpoints(): void
    {
        $provider = new OpenAiCompatibleProvider([
            'base_url' => 'https://api.example.com/v1/',
            'api_key' => 'example-secret-key',
            'name' => 'example',
        ]);

        $this->assertSame('https://api.example.com/v1', $provider->getBaseUrl());
        $this->assertSame('https://api.example.com/v1/chat/completions', $provider->getChatEndpoint());
        $this->assertSame('https://api.example.com/v1/models', $provider->getModelsEndpoint());
        $this->assertSame('https://api.example.com/v1/embeddings', $provider->getEmbeddingsEndpoint());
        $this->assertNull($provider->getBalanceEndpoint());
        $this->assertTrue($provider->supportsEmbeddings());
    }

    public function testCustomPathsAndBalanceEndpoint(): void
    {
        $provider = new OpenAiCompatibleProvider([
            'base_url' => 'https://gateway.test/api/',
            'chat_path' => '/v2/chat',
            'models_path' => 'https://catalog.test/models',
            'balance_path' => '/me/balance',
        ]);

        $this->assertSame('https://gateway.test/api/v2/chat', $provider->getChatEndpoint());
        $this->assertSame('https://catalog.test/models', $provider->getModelsEndpoint());
        $this->assertSame('https://gateway.test/api/me/balance', $provider->getBalanceEndpoint());
    }

    public function testAbsoluteBalanceEndpoint(): void
    {
        $provider = new OpenAiCompatibleProvider([
            'base_url' => 'https://gateway.test/v1',
            'balance_endpoint' => 'https://billing.test/balance',
        ]);

        $this->assertSame('https://billing.test/balance', $provider->getBalanceEndpoint());
    }

    public function testHeadersIncludeBearerAndExtraHeaders(): void
    {
        $provider = new OpenAiCompatibleProvider([
            'base_url' => 'https://gateway.test/v1',
            'api_key' => 'secret-123',
            'extra_headers' => [
                'X-Project' => 'demo',
            ],
        ]);

        $headers = $provider->buildHeaders();
        $this->assertSame('Bearer secret-123', $headers['Authorization']);
        $this->assertSame('demo', $headers['X-Project']);
        $this->assertSame('application/json', $headers['Content-Type']);
    }

    public function testHeadersWithoutKeyHaveNoAuthorization(): void
    {
        $provider = new OpenAiCompatibleProvider(['base_url' => 'https://gateway.test/v1']);
        $this->assertArrayNotHasKey('Authorization', $provider->buildHeaders());
    }

    public function testSupportsEmbeddingsCanBeDisabled(): void
    {
        $provider = new OpenAiCompatibleProvider([
            'base_url' => 'https://gateway.test/v1',
            'supports_embeddings' => false,
        ]);

        $this->assertFalse($provider->supportsEmbeddings());
    }

    public function testNormalizeInvalidApiKey(): void
    {
        $provider = new OpenAiCompatibleProvider([
            'base_url' => 'https://gateway.test/v1',
            'api_key' => 'super-secret-key',
            'name' => 'test',
        ]);

        $exception = $provider->normalizeError([
            'status_code' => 401,
            'json' => ['error' => ['message' => 'Invalid API key super-secret-key', 'code' => 'invalid_api_key', 'type' => 'authentication_error']],
            'raw' => '{"error":"Invalid API key super-secret-key"}',
        ]);

        $this->assertSame(AiGatewayException::CODE_INVALID_API_KEY, $exception->getErrorCode());
        $this->assertSame(401, $exception->getHttpStatus());
        $this->assertSame('test', $exception->getProvider());
        $this->assertStringNotContainsString('super-secret-key', $exception->getMessage());
        $this->assertStringNotContainsString('super-secret-key', json_encode($exception->getDetails(), JSON_UNESCAPED_UNICODE));
        $this->assertSame('invalid_api_key', $exception->getDetails()['provider_code'] ?? null);
    }

    public function testNormalizeInsufficientFunds(): void
    {
        $provider = new OpenAiCompatibleProvider(['base_url' => 'https://gateway.test/v1']);
        $exception = $provider->normalizeError([
            'status_code' => 402,
            'json' => ['error' => ['message' => 'Insufficient funds on balance', 'code' => 'insufficient_funds']],
        ]);

        $this->assertSame(AiGatewayException::CODE_INSUFFICIENT_FUNDS, $exception->getErrorCode());
        $this->assertSame(402, $exception->getHttpStatus());
        $this->assertStringContainsString('Insufficient funds', $exception->getMessage());
    }

    public function testNormalizeRateLimit(): void
    {
        $provider = new OpenAiCompatibleProvider(['base_url' => 'https://gateway.test/v1']);
        $exception = $provider->normalizeError([
            'status_code' => 429,
            'json' => ['error' => ['message' => 'Too many requests', 'code' => 'rate_limit_exceeded']],
        ]);

        $this->assertSame(AiGatewayException::CODE_RATE_LIMIT_EXCEEDED, $exception->getErrorCode());
    }

    public function testNormalizeModelNotAllowedAndNotFound(): void
    {
        $provider = new OpenAiCompatibleProvider(['base_url' => 'https://gateway.test/v1']);

        $notAllowed = $provider->normalizeError([
            'status_code' => 403,
            'json' => ['error' => ['message' => 'Model is not allowed for this key', 'code' => 'model_not_allowed']],
        ]);
        $this->assertSame(AiGatewayException::CODE_MODEL_NOT_ALLOWED, $notAllowed->getErrorCode());

        $notFound = $provider->normalizeError([
            'status_code' => 404,
            'json' => ['error' => ['message' => 'The model gpt-x does not exist', 'code' => 'model_not_found']],
        ]);
        $this->assertSame(AiGatewayException::CODE_MODEL_NOT_FOUND, $notFound->getErrorCode());
    }

    public function testNormalizeInvalidRequestServerAndNetwork(): void
    {
        $provider = new OpenAiCompatibleProvider(['base_url' => 'https://gateway.test/v1']);

        $badRequest = $provider->normalizeError([
            'status_code' => 400,
            'json' => ['error' => ['message' => 'Bad request', 'code' => 'invalid_request_error']],
        ]);
        $this->assertSame(AiGatewayException::CODE_INVALID_REQUEST, $badRequest->getErrorCode());

        $server = $provider->normalizeError([
            'status_code' => 503,
            'json' => null,
            'raw' => '<html>Service unavailable</html>',
        ]);
        $this->assertSame(AiGatewayException::CODE_SERVER_ERROR, $server->getErrorCode());
        $this->assertSame(503, $server->getHttpStatus());

        $network = $provider->normalizeError([
            'status_code' => 0,
            'json' => null,
            'raw' => '',
            'transport_error' => 'Connection timed out',
        ]);
        $this->assertSame(AiGatewayException::CODE_NETWORK_ERROR, $network->getErrorCode());
        $this->assertStringContainsString('timed out', $network->getMessage());
    }

    public function testNormalizeByMessageWhenProviderCodeMissing(): void
    {
        $provider = new OpenAiCompatibleProvider(['base_url' => 'https://gateway.test/v1']);

        $quota = $provider->normalizeError([
            'status_code' => 200,
            'json' => ['error' => ['message' => 'You exceeded your quota']],
        ]);
        $this->assertSame(AiGatewayException::CODE_INSUFFICIENT_FUNDS, $quota->getErrorCode());

        $invalid = $provider->normalizeError([
            'status_code' => 403,
            'json' => ['error' => ['message' => 'Incorrect API key provided']],
        ]);
        $this->assertSame(AiGatewayException::CODE_INVALID_API_KEY, $invalid->getErrorCode());
    }
}
