<?php

declare(strict_types=1);

namespace Zloizaya\Yii2AiGateway\services;

use Zloizaya\Yii2AiGateway\components\AiGatewayClient;
use Zloizaya\Yii2AiGateway\components\BalanceResult;
use Zloizaya\Yii2AiGateway\components\provider\ProviderRegistry;
use Zloizaya\Yii2AiGateway\models\ModelCache;
use Zloizaya\Yii2AiGateway\models\Setting;
use Yii;

/**
 * Проверка баланса/доступности провайдера с коротким кэшем в Yii::$app->cache.
 */
class BalanceService
{
    private ProviderRegistry $registry;

    /** @var array<string, mixed> */
    private array $options;

    /** @var callable|null */
    private $transport;

    /** @var callable(string, string): string|null */
    private $modelResolver;

    /**
     * @param array<string, mixed> $options
     */
    public function __construct(
        ProviderRegistry $registry,
        array $options = [],
        ?callable $transport = null,
        ?callable $modelResolver = null
    ) {
        $this->registry = $registry;
        $this->options = $options;
        $this->transport = $transport;
        $this->modelResolver = $modelResolver;
    }

    /**
     * Возвращает результат проверки баланса (из кэша или свежий).
     */
    public function check(?string $provider = null): BalanceResult
    {
        $providerName = $provider !== null ? trim($provider) : '';
        if ($providerName === '') {
            $providerName = $this->registry->getDefaultName();
        }

        $providerObject = $this->registry->get($providerName);
        $cache = $this->cache();
        $cacheKey = $this->cacheKey($providerName);
        $ttl = $this->cacheTtl();

        if ($cache !== null && $ttl > 0) {
            $cached = $cache->get($cacheKey);
            if (is_array($cached)) {
                return BalanceResult::fromArray($cached);
            }
        }

        $model = $this->resolveModel($providerName);
        $clientOptions = array_merge(
            $this->registry->getHttpOptions($providerName),
            $this->options,
            [
                'provider_name' => $providerName,
                'default_model' => $model,
            ]
        );
        $client = new AiGatewayClient($providerObject, $clientOptions, $this->transport);
        $result = $client->checkBalance();

        if ($cache !== null && $ttl > 0) {
            $cache->set($cacheKey, $result->toArray(), $ttl);
        }

        return $result;
    }

    /**
     * Сбрасывает кэш баланса для провайдера или для всех.
     */
    public function clearCache(?string $provider = null): void
    {
        $cache = $this->cache();
        if ($cache === null) {
            return;
        }

        if ($provider !== null && trim($provider) !== '') {
            $cache->delete($this->cacheKey(trim($provider)));

            return;
        }

        foreach ($this->registry->getNames() as $name) {
            $cache->delete($this->cacheKey($name));
        }
    }

    public function cacheKey(string $provider): string
    {
        return 'aigateway:balance:' . $provider;
    }

    private function resolveModel(string $providerName): string
    {
        if ($this->modelResolver !== null) {
            return trim((string)call_user_func($this->modelResolver, $providerName, ''));
        }

        $model = trim((string)($this->options['default_model'] ?? ''));
        if ($model === '') {
            $model = trim(Setting::get('default_model', ''));
        }
        if ($model === '') {
            $model = (string)($this->registry->getProviderInfo($providerName)['default_model'] ?? '');
        }
        if ($model === '') {
            try {
                $cached = ModelCache::find()
                    ->select('model_id')
                    ->where(['provider' => $providerName])
                    ->orderBy(['model_id' => SORT_ASC])
                    ->scalar();
                if (is_string($cached)) {
                    $model = trim($cached);
                }
            } catch (\Throwable) {
                $model = '';
            }
        }

        return $model;
    }

    private function cacheTtl(): int
    {
        if (isset($this->options['balance_cache_ttl']) && is_numeric($this->options['balance_cache_ttl'])) {
            return max(0, (int)$this->options['balance_cache_ttl']);
        }

        return max(0, Setting::getInt('balance_cache_ttl', 60));
    }

    private function cache(): ?\yii\caching\CacheInterface
    {
        if (!Yii::$app->has('cache')) {
            return null;
        }
        $cache = Yii::$app->get('cache');

        return $cache instanceof \yii\caching\CacheInterface ? $cache : null;
    }
}
