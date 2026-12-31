<?php

declare(strict_types=1);

namespace Zloizaya\Yii2AiGateway\Tests\Services;

use Zloizaya\Yii2AiGateway\components\provider\ProviderRegistry;
use Zloizaya\Yii2AiGateway\services\BalanceService;
use PHPUnit\Framework\TestCase;
use Yii;

/**
 * Проверка баланса и короткий кэш сервиса (без БД и сети).
 */
class BalanceServiceTest extends TestCase
{
    private function registry(): ProviderRegistry
    {
        return new ProviderRegistry([
            'default_provider' => 'alpha',
            'providers' => [
                'alpha' => [
                    'name' => 'alpha',
                    'base_url' => 'https://alpha.test/v1',
                    'balance_path' => '/balance',
                    'enabled' => true,
                ],
            ],
        ], ['AIGATEWAY_ALPHA_API_KEY' => 'test-key'], []);
    }

    protected function setUp(): void
    {
        Yii::$app->cache->delete('aigateway:balance:alpha');
    }

    protected function tearDown(): void
    {
        Yii::$app->cache->delete('aigateway:balance:alpha');
    }

    public function testCachesResultAndCanBeCleared(): void
    {
        $calls = 0;
        $service = new BalanceService(
            $this->registry(),
            ['balance_cache_ttl' => 60, 'retry_delay_ms' => 0, 'log_enabled' => false],
            static function () use (&$calls): array {
                $calls++;

                return ['status' => 200, 'json' => ['balance' => 500, 'currency' => 'RUB']];
            }
        );

        $first = $service->check();
        $this->assertTrue($first->ok);
        $this->assertSame(500.0, $first->balance);
        $this->assertSame('RUB', $first->currency);
        $this->assertSame(1, $calls);

        $second = $service->check();
        $this->assertTrue($second->ok);
        $this->assertSame(500.0, $second->balance);
        $this->assertSame(1, $calls);

        $service->clearCache('alpha');
        $third = $service->check();
        $this->assertTrue($third->ok);
        $this->assertSame(2, $calls);
    }

    public function testFailureIsCachedAndReturnedAsResult(): void
    {
        $calls = 0;
        $service = new BalanceService(
            $this->registry(),
            ['balance_cache_ttl' => 60, 'retry_delay_ms' => 0, 'log_enabled' => false],
            static function () use (&$calls): array {
                $calls++;

                return ['status' => 401, 'json' => ['error' => ['message' => 'Invalid API key', 'code' => 'invalid_api_key']]];
            }
        );

        $result = $service->check('alpha');
        $this->assertFalse($result->ok);
        $this->assertSame('invalid_api_key', $result->code);
        $this->assertSame(1, $calls);

        $service->check('alpha');
        $this->assertSame(1, $calls);
    }
}
