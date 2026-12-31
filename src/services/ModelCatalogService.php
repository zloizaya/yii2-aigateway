<?php

declare(strict_types=1);

namespace Zloizaya\Yii2AiGateway\services;

use Zloizaya\Yii2AiGateway\components\AiGatewayClient;
use Zloizaya\Yii2AiGateway\components\AiGatewayException;
use Zloizaya\Yii2AiGateway\components\provider\AiGatewayProviderInterface;
use Zloizaya\Yii2AiGateway\components\provider\ProviderRegistry;
use Zloizaya\Yii2AiGateway\models\ModelCache;
use Zloizaya\Yii2AiGateway\models\Setting;
use Yii;
use yii\helpers\Json;

/**
 * Каталог моделей провайдеров: GET /models, кэш в {{%ai_model_cache}}, TTL
 * и выбор модели по критериям/цене/контексту.
 */
class ModelCatalogService
{
    private ProviderRegistry $registry;

    /** @var array<string, mixed> */
    private array $options;

    /** @var callable|null */
    private $transport;

    private ?int $ttl;

    /**
     * @param array<string, mixed> $options
     * @param callable|null $transport
     */
    public function __construct(
        ProviderRegistry $registry,
        array $options = [],
        ?callable $transport = null,
        ?int $ttl = null
    ) {
        $this->registry = $registry;
        $this->options = $options;
        $this->transport = $transport;
        $this->ttl = $ttl;
    }

    /**
     * Разбирает ответ GET /models в нормализованные строки для ModelCache.
     *
     * Поддерживает OpenAI-формат {data: [...]}, {models: [...]} и плоский список.
     * prices извлекаются из pricing/price или известных плоских полей.
     *
     * @param array<array-key, mixed> $response
     * @return array<int, array{provider: string, model_id: string, name: string, pricing_json: string|null, context_length: int|null}>
     */
    public static function parseModelsResponse(array $response, string $provider = ''): array
    {
        $items = null;
        if (is_array($response['data'] ?? null)) {
            $items = $response['data'];
        } elseif (is_array($response['models'] ?? null)) {
            $items = $response['models'];
        } elseif (array_is_list($response)) {
            $items = $response;
        }

        if (!is_array($items)) {
            return [];
        }

        $result = [];
        $seen = [];
        foreach ($items as $item) {
            if (is_string($item)) {
                $modelId = trim($item);
                if ($modelId === '' || isset($seen[$modelId])) {
                    continue;
                }
                $seen[$modelId] = true;
                $result[] = [
                    'provider' => $provider,
                    'model_id' => $modelId,
                    'name' => $modelId,
                    'pricing_json' => null,
                    'context_length' => null,
                ];
                continue;
            }

            if (!is_array($item)) {
                continue;
            }

            $modelId = '';
            foreach (['id', 'model', 'model_id', 'slug'] as $key) {
                if (isset($item[$key]) && is_scalar($item[$key]) && trim((string)$item[$key]) !== '') {
                    $modelId = trim((string)$item[$key]);
                    break;
                }
            }
            if ($modelId === '' || isset($seen[$modelId])) {
                continue;
            }
            $seen[$modelId] = true;

            $name = '';
            foreach (['name', 'display_name', 'title', 'label'] as $key) {
                if (isset($item[$key]) && is_scalar($item[$key]) && trim((string)$item[$key]) !== '') {
                    $name = trim((string)$item[$key]);
                    break;
                }
            }

            $context = null;
            foreach (['context_length', 'context_window', 'max_context_length', 'max_context', 'context'] as $key) {
                if (isset($item[$key]) && is_numeric($item[$key]) && (int)$item[$key] > 0) {
                    $context = (int)$item[$key];
                    break;
                }
            }

            $pricing = self::extractPricing($item);
            $result[] = [
                'provider' => $provider,
                'model_id' => $modelId,
                'name' => $name !== '' ? $name : $modelId,
                'pricing_json' => $pricing === [] ? null : Json::encode($pricing, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                'context_length' => $context,
            ];
        }

        return $result;
    }

    /**
     * Свеж ли кэш каталога по TTL.
     */
    public static function isCacheFresh(?int $updatedAt, int $ttl, ?int $now = null): bool
    {
        if ($updatedAt === null || $updatedAt <= 0 || $ttl <= 0) {
            return false;
        }

        return (($now ?? time()) - $updatedAt) < $ttl;
    }

    /**
     * Выбирает модель из нормализованных элементов по критериям.
     *
     * Критерии: query/id (подстрока), min_context, max_price_in,
     * max_price_out, max_price (сумма), sort (cheapest|context_desc|name).
     *
     * @param array<int, mixed> $items
     * @param array<string, mixed> $criteria
     * @return array<string, mixed>|null
     */
    public static function selectFromItems(array $items, array $criteria = []): ?array
    {
        $calculator = new CostCalculator();
        $query = isset($criteria['query']) && is_string($criteria['query'])
            ? mb_strtolower(trim($criteria['query']), 'UTF-8')
            : '';
        if ($query === '' && isset($criteria['id']) && is_string($criteria['id'])) {
            $query = mb_strtolower(trim($criteria['id']), 'UTF-8');
        }
        $minContext = isset($criteria['min_context']) && is_numeric($criteria['min_context'])
            ? (int)$criteria['min_context']
            : null;
        $maxPriceIn = isset($criteria['max_price_in']) && is_numeric($criteria['max_price_in'])
            ? (float)$criteria['max_price_in']
            : null;
        $maxPriceOut = isset($criteria['max_price_out']) && is_numeric($criteria['max_price_out'])
            ? (float)$criteria['max_price_out']
            : null;
        $maxPrice = isset($criteria['max_price']) && is_numeric($criteria['max_price'])
            ? (float)$criteria['max_price']
            : null;

        $filtered = [];
        foreach ($items as $item) {
            if (!is_array($item)) {
                continue;
            }
            $modelId = trim((string)($item['model_id'] ?? $item['id'] ?? ''));
            if ($modelId === '') {
                continue;
            }
            $name = trim((string)($item['name'] ?? $modelId));
            if ($query !== '') {
                $haystack = mb_strtolower($modelId . ' ' . $name, 'UTF-8');
                if (!str_contains($haystack, $query)) {
                    continue;
                }
            }
            if ($minContext !== null) {
                $context = isset($item['context_length']) && is_numeric($item['context_length'])
                    ? (int)$item['context_length']
                    : 0;
                if ($context < $minContext) {
                    continue;
                }
            }

            $pricing = $calculator->parsePricingJson(
                isset($item['pricing_json']) && is_string($item['pricing_json']) ? $item['pricing_json'] : null
            );
            [$priceIn, $priceOut] = $calculator->extractPrices($pricing);
            if ($maxPriceIn !== null && $priceIn > $maxPriceIn) {
                continue;
            }
            if ($maxPriceOut !== null && $priceOut > $maxPriceOut) {
                continue;
            }
            if ($maxPrice !== null && ($priceIn + $priceOut) > $maxPrice) {
                continue;
            }

            $item['_price_in'] = $priceIn;
            $item['_price_out'] = $priceOut;
            $item['model_id'] = $modelId;
            $filtered[] = $item;
        }

        if ($filtered === []) {
            return null;
        }

        $sort = (string)($criteria['sort'] ?? 'cheapest');
        usort($filtered, static function (array $a, array $b) use ($sort): int {
            if ($sort === 'context_desc') {
                return ((int)($b['context_length'] ?? 0)) <=> ((int)($a['context_length'] ?? 0));
            }
            if ($sort === 'name') {
                return strcmp((string)($a['name'] ?? $a['model_id']), (string)($b['name'] ?? $b['model_id']));
            }

            $scoreA = (float)$a['_price_in'] + (float)$a['_price_out'];
            $scoreB = (float)$b['_price_in'] + (float)$b['_price_out'];
            if ($scoreA !== $scoreB) {
                return $scoreA <=> $scoreB;
            }

            return strcmp((string)$a['model_id'], (string)$b['model_id']);
        });

        unset($filtered[0]['_price_in'], $filtered[0]['_price_out']);

        return $filtered[0];
    }

    /**
     * Модели провайдера с учётом TTL кэша.
     *
     * @return ModelCache[]
     */
    public function getModels(?string $provider = null, bool $refresh = false): array
    {
        $providerName = $this->resolveProviderName($provider);
        $providerObject = $this->registry->get($providerName);

        $cached = $this->findCached($providerName);
        $ttl = $this->ttl();
        $latest = $cached === [] ? null : max(array_map(static fn (ModelCache $m): int => (int)$m->updated_at, $cached));

        if (!$refresh && $cached !== [] && self::isCacheFresh($latest, $ttl)) {
            return $cached;
        }

        try {
            $rows = $this->fetchAndStore($providerObject, $providerName);
        } catch (AiGatewayException $e) {
            if (!$refresh && $cached !== []) {
                Yii::warning(
                    Json::encode([
                        'event' => 'catalog.refresh_failed',
                        'provider' => $providerName,
                        'error_code' => $e->getErrorCode(),
                    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                    'aigateway'
                );

                return $cached;
            }

            throw $e;
        }

        return $rows;
    }

    /**
     * Принудительно обновляет каталог и возвращает количество моделей.
     */
    public function refresh(?string $provider = null): int
    {
        return count($this->getModels($provider, true));
    }

    /**
     * Выбирает модель из кэша (при необходимости обновляет каталог).
     *
     * @param array<string, mixed> $criteria
     */
    public function selectModel(array $criteria = [], ?string $provider = null, bool $refresh = false): ?ModelCache
    {
        $providerName = $this->resolveProviderName($provider);
        $models = $this->getModels($providerName, $refresh);

        $items = [];
        foreach ($models as $model) {
            $items[] = [
                'provider' => $model->provider,
                'model_id' => $model->model_id,
                'name' => $model->name ?? $model->model_id,
                'pricing_json' => $model->pricing_json,
                'context_length' => $model->context_length,
            ];
        }

        $selected = self::selectFromItems($items, $criteria);
        if ($selected === null) {
            return null;
        }

        foreach ($models as $model) {
            if ($model->model_id === $selected['model_id']) {
                return $model;
            }
        }

        return null;
    }

    /**
     * Возвращает pricing_json модели из кэша или null.
     */
    public function getPricingJson(string $provider, string $model): ?string
    {
        try {
            $row = ModelCache::find()
                ->select('pricing_json')
                ->where(['provider' => $provider, 'model_id' => $model])
                ->asArray()
                ->one();
        } catch (\Throwable) {
            return null;
        }

        $pricing = is_array($row) ? ($row['pricing_json'] ?? null) : null;

        return is_string($pricing) && trim($pricing) !== '' ? $pricing : null;
    }

    private function resolveProviderName(?string $provider): string
    {
        $provider = $provider !== null ? trim($provider) : '';
        if ($provider !== '') {
            return $provider;
        }

        return $this->registry->getDefaultName();
    }

    /**
     * @return ModelCache[]
     */
    private function findCached(string $provider): array
    {
        try {
            return ModelCache::find()
                ->where(['provider' => $provider])
                ->orderBy(['model_id' => SORT_ASC])
                ->all();
        } catch (\Throwable) {
            return [];
        }
    }

    /**
     * @return ModelCache[]
     */
    private function fetchAndStore(AiGatewayProviderInterface $provider, string $providerName): array
    {
        $clientOptions = array_merge(
            $this->registry->getHttpOptions($providerName),
            $this->options,
            ['provider_name' => $providerName]
        );
        $client = new AiGatewayClient($provider, $clientOptions, $this->transport);
        $response = $client->models();
        $rows = self::parseModelsResponse($response, $providerName);

        $now = time();
        $ids = array_column($rows, 'model_id');

        try {
            $transaction = Yii::$app->db->beginTransaction();
            try {
                foreach ($rows as $row) {
                    $model = ModelCache::findOne(['provider' => $providerName, 'model_id' => $row['model_id']]);
                    if ($model === null) {
                        $model = new ModelCache();
                        $model->provider = $providerName;
                        $model->model_id = $row['model_id'];
                    }
                    $model->name = $row['name'];
                    $model->pricing_json = $row['pricing_json'];
                    $model->context_length = $row['context_length'];
                    $model->updated_at = $now;
                    $model->save(false);
                }

                if ($ids === []) {
                    ModelCache::deleteAll(['provider' => $providerName]);
                } else {
                    ModelCache::deleteAll([
                        'and',
                        ['provider' => $providerName],
                        ['not in', 'model_id', $ids],
                    ]);
                }
                $transaction->commit();
            } catch (\Throwable $e) {
                if ($transaction->getIsActive()) {
                    $transaction->rollBack();
                }
                throw $e;
            }
        } catch (\Throwable $e) {
            throw new AiGatewayException(
                AiGatewayException::CODE_UNKNOWN,
                'Не удалось сохранить каталог моделей: ' . $e->getMessage(),
                0,
                [],
                $providerName,
                $e
            );
        }

        return $this->findCached($providerName);
    }

    private function ttl(): int
    {
        if ($this->ttl !== null) {
            return max(0, $this->ttl);
        }
        if (isset($this->options['catalog_ttl']) && is_numeric($this->options['catalog_ttl'])) {
            return max(0, (int)$this->options['catalog_ttl']);
        }

        return max(0, Setting::getInt('catalog_ttl', 86400));
    }

    /**
     * Извлекает pricing из элемента ответа каталога.
     *
     * @param array<string, mixed> $item
     * @return array<string, mixed>
     */
    private static function extractPricing(array $item): array
    {
        foreach (['pricing', 'price', 'costs'] as $key) {
            if (!array_key_exists($key, $item)) {
                continue;
            }
            $value = $item[$key];
            if (is_string($value) && trim($value) !== '') {
                try {
                    $decoded = Json::decode($value, true);
                    $value = is_array($decoded) ? $decoded : null;
                } catch (\Throwable) {
                    $value = null;
                }
            }
            if (is_array($value) && $value !== []) {
                return $value;
            }
        }

        $pricing = [];
        $knownKeys = [
            'price_in',
            'price_out',
            'priceIn',
            'priceOut',
            'input_price',
            'output_price',
            'prompt_price',
            'completion_price',
            'prompt',
            'completion',
            'input',
            'output',
        ];
        foreach ($knownKeys as $key) {
            if (array_key_exists($key, $item) && is_numeric($item[$key])) {
                $pricing[$key] = $item[$key];
            }
        }

        return $pricing;
    }
}
