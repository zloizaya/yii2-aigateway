<?php

declare(strict_types=1);

namespace Zloizaya\Yii2AiGateway\Tests\Services;

use Zloizaya\Yii2AiGateway\components\AiGatewayException;
use Zloizaya\Yii2AiGateway\components\provider\ProviderRegistry;
use Zloizaya\Yii2AiGateway\services\EmbeddingService;
use PHPUnit\Framework\TestCase;
use yii\helpers\Json;

/**
 * Эмбеддинги: вызов провайдера или явное исключение при неподдержке.
 */
class EmbeddingServiceTest extends TestCase
{
    /**
     * @param array<string, mixed> $providerConfig
     */
    private function registry(array $providerConfig = []): ProviderRegistry
    {
        return new ProviderRegistry([
            'default_provider' => 'alpha',
            'providers' => [
                'alpha' => array_merge([
                    'name' => 'alpha',
                    'base_url' => 'https://alpha.test/v1',
                    'api_key' => '',
                    'supports_embeddings' => true,
                    'enabled' => true,
                ], $providerConfig),
            ],
        ], ['AIGATEWAY_ALPHA_API_KEY' => 'test-key'], []);
    }

    public function testEmbeddingCallReturnsProviderResponse(): void
    {
        $capturedUrl = '';
        $capturedBody = null;
        $service = new EmbeddingService(
            $this->registry(),
            ['retry_delay_ms' => 0, 'log_enabled' => false],
            function (string $method, string $url, array $headers, ?string $body) use (&$capturedUrl, &$capturedBody): array {
                $capturedUrl = $url;
                $capturedBody = Json::decode((string)$body, true);

                return ['status' => 200, 'json' => ['data' => [['embedding' => [0.5, 0.6]]]]];
            }
        );

        $result = $service->embed('emb-model', 'Текст', 'alpha', ['encoding_format' => 'float']);

        $this->assertSame('https://alpha.test/v1/embeddings', $capturedUrl);
        $this->assertSame('emb-model', $capturedBody['model']);
        $this->assertSame('Текст', $capturedBody['input']);
        $this->assertSame('float', $capturedBody['encoding_format']);
        $this->assertSame([0.5, 0.6], $result['data'][0]['embedding']);
    }

    public function testUnsupportedProviderThrowsExplicitlyWithoutHttp(): void
    {
        $calls = 0;
        $service = new EmbeddingService(
            $this->registry(['supports_embeddings' => false]),
            ['retry_delay_ms' => 0, 'log_enabled' => false],
            static function () use (&$calls): array {
                $calls++;

                return ['status' => 200, 'json' => []];
            }
        );

        try {
            $service->embeddings('emb-model', 'Текст');
            $this->fail('Ожидалось исключение.');
        } catch (AiGatewayException $e) {
            $this->assertSame(AiGatewayException::CODE_EMBEDDINGS_NOT_SUPPORTED, $e->getErrorCode());
        }
        $this->assertSame(0, $calls);
    }

    public function testEmptyModelOrInputThrowsInvalidRequest(): void
    {
        $service = new EmbeddingService($this->registry(), ['log_enabled' => false]);

        try {
            $service->embed('', 'Текст');
            $this->fail('Ожидалось исключение.');
        } catch (AiGatewayException $e) {
            $this->assertSame(AiGatewayException::CODE_INVALID_REQUEST, $e->getErrorCode());
        }

        try {
            $service->embed('model', []);
            $this->fail('Ожидалось исключение.');
        } catch (AiGatewayException $e) {
            $this->assertSame(AiGatewayException::CODE_INVALID_REQUEST, $e->getErrorCode());
        }
    }
}
