<?php

declare(strict_types=1);

namespace Zloizaya\Yii2AiGateway\components;

use Zloizaya\Yii2AiGateway\components\provider\AiGatewayProviderInterface;
use Zloizaya\Yii2AiGateway\components\provider\ProviderRegistry;
use Zloizaya\Yii2AiGateway\models\ModelCache;
use Zloizaya\Yii2AiGateway\models\ProviderConfig;
use Zloizaya\Yii2AiGateway\models\Setting;
use Zloizaya\Yii2AiGateway\services\BalanceService;
use Zloizaya\Yii2AiGateway\services\ChatService;
use Zloizaya\Yii2AiGateway\services\CostCalculator;
use Zloizaya\Yii2AiGateway\services\EmbeddingService;
use Zloizaya\Yii2AiGateway\services\ModelCatalogService;
use Yii;
use yii\base\Component;

/**
 * Публичный фасад ИИ-шлюза: Yii::$app->aigateway.
 *
 * @property-read ProviderRegistry $providerRegistry
 */
class AiGateway extends Component
{
    /**
     * Готовый реестр провайдеров (для тестов/особых сценариев).
     */
    public ?ProviderRegistry $registry = null;

    /**
     * Дополнительные HTTP/сервисные опции.
     *
     * @var array<string, mixed>
     */
    public array $options = [];

    /**
     * Подмена HTTP-транспорта для тестов.
     *
     * @var callable|null
     */
    public $transport = null;

    /**
     * Путь к файлу конфигурации провайдеров (поддерживает алиасы Yii,
     * например '@app/config/aigateway.php'). Если не задан — используются
     * встроенные значения и params['aigateway'].
     */
    public ?string $configPath = null;

    /**
     * Дополнительная конфигурация поверх файла (например, providers).
     *
     * @var array<string, mixed>
     */
    public array $config = [];

    public function init(): void
    {
        parent::init();
    }

    /**
     * Реестр провайдеров с учётом настроек из БД и overrides из ProviderConfig.
     */
    public function providerRegistry(): ProviderRegistry
    {
        if ($this->registry !== null) {
            return $this->registry;
        }

        $params = [];
        if (Yii::$app->has('params')) {
            $params = (array)(Yii::$app->params['aigateway'] ?? []);
        }

        $stored = Setting::getStoredValues();
        foreach ([
            Setting::KEY_DEFAULT_PROVIDER,
            Setting::KEY_DEFAULT_MODEL,
            Setting::KEY_DEFAULT_MAX_TOKENS,
            Setting::KEY_DEFAULT_TEMPERATURE,
            Setting::KEY_CATALOG_TTL,
            Setting::KEY_LOG_RETENTION_DAYS,
            Setting::KEY_BALANCE_CACHE_TTL,
        ] as $key) {
            if (isset($stored[$key]) && trim($stored[$key]) !== '') {
                $params[$key] = $stored[$key];
            }
        }

        $gatewayConfig = GatewayConfig::fromSources($this->configPath, $this->config, $params);
        $this->registry = new ProviderRegistry(
            $gatewayConfig->config(),
            null,
            $params,
            ProviderConfig::getOverrides()
        );

        return $this->registry;
    }

    /**
     * Провайдер по имени или провайдер по умолчанию.
     */
    public function provider(?string $name = null): AiGatewayProviderInterface
    {
        $registry = $this->providerRegistry();
        if ($name !== null && trim($name) !== '') {
            return $registry->get(trim($name));
        }

        return $registry->getDefault();
    }

    /**
     * Отправляет запрос чата.
     *
     * @param string|null $model Модель; null/пусто — из настроек
     * @param string|null $prompt Пользовательский промпт (добавляется в конец messages)
     * @param array<int, array<string, mixed>>|null $messages История сообщений
     * @param array<string, mixed> $options max_tokens, temperature, system_prompt, system_prompt_id, top_p и т. п.
     * @param string|null $provider Провайдер; null — по умолчанию
     */
    public function chat(
        ?string $model = null,
        ?string $prompt = null,
        ?array $messages = null,
        array $options = [],
        ?string $provider = null
    ): ChatResponse {
        $params = $options;
        if ($model !== null && trim($model) !== '') {
            $params['model'] = $model;
        }
        if ($provider !== null && trim($provider) !== '') {
            $params['provider'] = $provider;
        }
        if ($prompt !== null) {
            $params['prompt'] = $prompt;
        }
        if ($messages !== null) {
            $params['messages'] = $messages;
        }

        return $this->createChatService()->chat($params);
    }

    /**
     * Каталог моделей провайдера (с учётом TTL кэша).
     *
     * @return \Zloizaya\Yii2AiGateway\models\ModelCache[]
     */
    public function models(?string $provider = null, bool $refresh = false): array
    {
        return $this->createModelCatalogService()->getModels($provider, $refresh);
    }

    /**
     * Проверка баланса/доступности провайдера.
     */
    public function balance(?string $provider = null): BalanceResult
    {
        return $this->createBalanceService()->check($provider);
    }

    /**
     * Эмбеддинги.
     *
     * @param array<int, string>|string $input
     * @param array<string, mixed> $extra
     * @return array<string, mixed>
     */
    public function embeddings(string $model, array|string $input, ?string $provider = null, array $extra = []): array
    {
        return $this->createEmbeddingService()->embed($model, $input, $provider, $extra);
    }

    /**
     * Стоимость по usage и ценам из кэша каталога (0, если цен нет).
     *
     * @param array<string, mixed> $usage
     */
    public function cost(array $usage, string $model, ?string $provider = null): float
    {
        $registry = $this->providerRegistry();
        $providerName = $provider !== null ? trim($provider) : '';
        if ($providerName === '') {
            $providerName = $registry->getDefaultName();
        }

        return (new CostCalculator())->calculateFromJson(
            $usage,
            ModelCache::findPricingJson($providerName, $model)
        );
    }

    /**
     * Безопасное описание провайдеров (маска ключа, источник ключа, URL).
     *
     * @return array<string, array<string, mixed>>
     */
    public function providers(): array
    {
        return $this->providerRegistry()->describe();
    }

    /**
     * Каталог моделей с принудительным обновлением (для админки/CLI).
     */
    public function refreshModels(?string $provider = null): int
    {
        return $this->createModelCatalogService()->refresh($provider);
    }

    /**
     * Сервис проверки баланса (для сброса кэша).
     */
    public function balanceService(): BalanceService
    {
        return $this->createBalanceService();
    }

    private function createChatService(): ChatService
    {
        return new ChatService($this->providerRegistry(), $this->options, $this->transport);
    }

    private function createModelCatalogService(): ModelCatalogService
    {
        return new ModelCatalogService($this->providerRegistry(), $this->options, $this->transport);
    }

    private function createBalanceService(): BalanceService
    {
        return new BalanceService($this->providerRegistry(), $this->options, $this->transport);
    }

    private function createEmbeddingService(): EmbeddingService
    {
        return new EmbeddingService($this->providerRegistry(), $this->options, $this->transport);
    }
}
