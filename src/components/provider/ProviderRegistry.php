<?php

declare(strict_types=1);

namespace Zloizaya\Yii2AiGateway\components\provider;

use Zloizaya\Yii2AiGateway\components\AiGatewayException;
use Zloizaya\Yii2AiGateway\components\GatewayConfig;
use yii\helpers\Json;

/**
 * Реестр провайдеров ИИ-шлюза.
 *
 * Загружает конфигурацию через `GatewayConfig` (файл `configPath`, массив `config`
 * компонента шлюза и `params['aigateway']`).
 * Приоритет API-ключа: env (`AIGATEWAY_<PROVIDER>_API_KEY`, затем
 * `AIGATEWAY_API_KEY`) → конфигурационный файл → params['aigateway'].
 * Конструктор принимает конфиг/окружение/params явно — для тестов без env.
 */
final class ProviderRegistry
{
    /** @var array<string, mixed> */
    private array $config;

    /** @var array<string, mixed> */
    private array $params;

    /** @var array<string, string|bool|null>|null */
    private ?array $environment;

    /** @var array<string, array<string, mixed>> */
    private array $overrides;

    /** @var array<string, array<string, mixed>> */
    private array $definitions = [];

    /** @var array<string, array<string, mixed>> */
    private array $infos = [];

    /** @var array<string, AiGatewayProviderInterface> */
    private array $instances = [];

    private string $defaultProvider = '';

    /**
     * @param array<string, mixed>|null $config Конфигурация шлюза; null — загрузить через GatewayConfig
     * @param array<string, string|bool|null>|null $environment Переменные окружения для тестов; null — getenv()
     * @param array<string, mixed>|null $params Секция params['aigateway']; null — из приложения (только при загрузке файла)
     * @param array<string, array<string, mixed>> $overrides Несекретные overrides из ProviderConfig
     */
    public function __construct(
        ?array $config = null,
        ?array $environment = null,
        ?array $params = null,
        array $overrides = []
    ) {
        $this->environment = $environment;
        $this->overrides = $overrides;

        if ($config === null) {
            $gatewayConfig = GatewayConfig::forApplication();
            $config = $gatewayConfig->config();
            if ($params === null) {
                $params = $gatewayConfig->params();
            }
        }

        $this->config = $config;
        $this->params = $params ?? [];
        $this->buildDefinitions();
    }

    /**
     * Возвращает включённого провайдера по имени.
     *
     * @throws AiGatewayException если провайдер не найден или отключён
     */
    public function get(string $name): AiGatewayProviderInterface
    {
        $name = trim($name);
        if (!isset($this->definitions[$name])) {
            throw new AiGatewayException(
                AiGatewayException::CODE_PROVIDER_NOT_FOUND,
                'Провайдер «' . $name . '» не найден в конфигурации.',
                0,
                [],
                $name
            );
        }

        if (!$this->isEnabled($name)) {
            throw new AiGatewayException(
                AiGatewayException::CODE_PROVIDER_DISABLED,
                'Провайдер «' . $name . '» отключён.',
                0,
                [],
                $name
            );
        }

        if (!isset($this->instances[$name])) {
            $this->instances[$name] = $this->createProvider($name, $this->definitions[$name]);
        }

        return $this->instances[$name];
    }

    /**
     * Все включённые провайдеры, ключ — имя провайдера.
     *
     * @return array<string, AiGatewayProviderInterface>
     */
    public function all(): array
    {
        $result = [];
        foreach (array_keys($this->definitions) as $name) {
            if ($this->isEnabled($name)) {
                $result[$name] = $this->get($name);
            }
        }

        return $result;
    }

    /**
     * Провайдер по умолчанию.
     */
    public function getDefault(): AiGatewayProviderInterface
    {
        return $this->get($this->getDefaultName());
    }

    /**
     * Имя провайдера по умолчанию.
     */
    public function getDefaultName(): string
    {
        return $this->defaultProvider;
    }

    /**
     * Все имена провайдеров из конфигурации (включая отключённые).
     *
     * @return array<int, string>
     */
    public function getNames(): array
    {
        return array_keys($this->definitions);
    }

    public function isEnabled(string $name): bool
    {
        $definition = $this->definitions[$name] ?? null;

        return is_array($definition) && (bool)($definition['enabled'] ?? false);
    }

    /**
     * Безопасное описание провайдеров для админки/CLI: без API-ключа.
     *
     * @return array<string, array<string, mixed>>
     */
    public function describe(): array
    {
        $result = [];
        foreach ($this->infos as $name => $info) {
            $info['default'] = $name === $this->defaultProvider;
            $result[$name] = $info;
        }

        return $result;
    }

    /**
     * Безопасное описание одного провайдера.
     *
     * @return array<string, mixed>
     */
    public function getProviderInfo(string $name): array
    {
        if (!isset($this->infos[$name])) {
            throw new AiGatewayException(
                AiGatewayException::CODE_PROVIDER_NOT_FOUND,
                'Провайдер «' . $name . '» не найден в конфигурации.',
                0,
                [],
                $name
            );
        }

        $info = $this->infos[$name];
        $info['default'] = $name === $this->defaultProvider;

        return $info;
    }

    /**
     * HTTP-опции клиента с учётом общих и провайдерских настроек.
     *
     * @param array<string, mixed> $extra
     * @return array<string, mixed>
     */
    public function getHttpOptions(?string $providerName = null, array $extra = []): array
    {
        $defaults = [
            'timeout' => 30,
            'retries' => 1,
            'retry_delay_ms' => 500,
            'ssl_verify' => true,
            'log_enabled' => true,
        ];

        $options = array_merge(
            $defaults,
            is_array($this->config['http'] ?? null) ? $this->config['http'] : [],
            is_array($this->params['http'] ?? null) ? $this->params['http'] : []
        );

        if ($providerName !== null && isset($this->definitions[$providerName])) {
            $definition = $this->definitions[$providerName];
            foreach (['timeout', 'retries', 'retry_delay_ms', 'ssl_verify', 'log_enabled', 'default_max_tokens', 'default_model'] as $key) {
                if (array_key_exists($key, $definition)) {
                    $options[$key] = $definition[$key];
                }
            }
        }

        $options['provider_name'] = (string)$providerName;

        return array_merge($options, $extra);
    }

    /**
     * Собирает определения провайдеров из конфигурации, params и overrides.
     */
    private function buildDefinitions(): void
    {
        $configProviders = is_array($this->config['providers'] ?? null) ? $this->config['providers'] : [];
        $paramProviders = is_array($this->params['providers'] ?? null) ? $this->params['providers'] : [];

        $names = array_values(array_unique(array_merge(array_keys($configProviders), array_keys($paramProviders))));

        $configDefault = trim((string)($this->config['default_provider'] ?? ''));
        $paramDefault = trim((string)($this->params['default_provider'] ?? ''));
        $envDefault = $this->env('AIGATEWAY_PROVIDER');
        $this->defaultProvider = $envDefault ?? ($paramDefault !== '' ? $paramDefault : $configDefault);
        if ($this->defaultProvider === '' && $names !== []) {
            $this->defaultProvider = (string)$names[0];
        }

        $envGlobalKey = $this->env('AIGATEWAY_API_KEY');
        $envBaseUrl = $this->env('AIGATEWAY_BASE_URL');

        foreach ($names as $name) {
            $name = (string)$name;
            $configProvider = is_array($configProviders[$name] ?? null) ? $configProviders[$name] : [];
            $paramsProvider = is_array($paramProviders[$name] ?? null) ? $paramProviders[$name] : [];

            $merged = array_merge($configProvider, $paramsProvider);
            unset($merged['_api_key_source']);

            $envSpecificKey = $this->env('AIGATEWAY_' . $this->envSuffix($name) . '_API_KEY');
            $configKey = trim((string)($configProvider['api_key'] ?? ''));
            $paramsKey = trim((string)($paramsProvider['api_key'] ?? ''));

            if ($envSpecificKey !== null) {
                $resolvedKey = $envSpecificKey;
                $keySource = 'env';
            } elseif ($envGlobalKey !== null) {
                $resolvedKey = $envGlobalKey;
                $keySource = 'env';
            } elseif ($configKey !== '') {
                $resolvedKey = $configKey;
                $keySource = 'config';
            } elseif ($paramsKey !== '') {
                $resolvedKey = $paramsKey;
                $keySource = 'params';
            } else {
                $resolvedKey = '';
                $keySource = 'none';
            }

            $merged['api_key'] = $resolvedKey;

            $extraHeaders = [];
            if (is_array($configProvider['extra_headers'] ?? null)) {
                $extraHeaders = $configProvider['extra_headers'];
            }
            if (is_array($paramsProvider['extra_headers'] ?? null)) {
                $extraHeaders = array_merge($extraHeaders, $paramsProvider['extra_headers']);
            }

            $override = is_array($this->overrides[$name] ?? null) ? $this->overrides[$name] : [];
            if (array_key_exists('base_url', $override) && trim((string)$override['base_url']) !== '') {
                $merged['base_url'] = (string)$override['base_url'];
            }
            if (array_key_exists('enabled', $override)) {
                $merged['enabled'] = (bool)$override['enabled'];
            }
            if (array_key_exists('supports_embeddings', $override)) {
                $merged['supports_embeddings'] = (bool)$override['supports_embeddings'];
            }
            $overrideExtra = $override['extra_headers'] ?? [];
            if (is_string($overrideExtra) && trim($overrideExtra) !== '') {
                try {
                    $decoded = Json::decode($overrideExtra, true);
                    $overrideExtra = is_array($decoded) ? $decoded : [];
                } catch (\Throwable) {
                    $overrideExtra = [];
                }
            }
            if (is_array($overrideExtra)) {
                $extraHeaders = array_merge($extraHeaders, $overrideExtra);
            }

            $merged['extra_headers'] = $extraHeaders;
            $merged['class'] = isset($merged['class']) && is_string($merged['class']) && $merged['class'] !== ''
                ? $merged['class']
                : OpenAiCompatibleProvider::class;
            $merged['enabled'] = self::toBool($merged['enabled'] ?? true, true);
            $merged['supports_embeddings'] = self::toBool($merged['supports_embeddings'] ?? true, true);
            $merged['base_url'] = rtrim(trim((string)($merged['base_url'] ?? '')), '/');
            $merged['name'] = $name;

            if ($name === $this->defaultProvider && $envBaseUrl !== null) {
                $merged['base_url'] = rtrim($envBaseUrl, '/');
            }

            $this->definitions[$name] = $merged;

            $this->infos[$name] = [
                'name' => $name,
                'label' => (string)($merged['label'] ?? $name),
                'class' => (string)$merged['class'],
                'base_url' => (string)$merged['base_url'],
                'enabled' => (bool)$merged['enabled'],
                'supports_embeddings' => (bool)$merged['supports_embeddings'],
                'extra_headers' => $extraHeaders,
                'api_key_source' => $keySource,
                'api_key_mask' => self::maskKey($resolvedKey),
                'api_key_configured' => $resolvedKey !== '',
                'default' => $name === $this->defaultProvider,
                'default_model' => (string)($merged['default_model'] ?? ''),
                'balance_endpoint' => $merged['balance_endpoint'] ?? $merged['balance_path'] ?? null,
            ];
        }
    }

    /**
     * @param array<string, mixed> $definition
     */
    private function createProvider(string $name, array $definition): AiGatewayProviderInterface
    {
        $class = $definition['class'] ?? OpenAiCompatibleProvider::class;
        if (!is_string($class) || !class_exists($class)) {
            throw new AiGatewayException(
                AiGatewayException::CODE_PROVIDER_CONFIG_ERROR,
                'Класс провайдера «' . $name . '» не найден.',
                0,
                [],
                $name
            );
        }
        if (!is_a($class, AiGatewayProviderInterface::class, true)) {
            throw new AiGatewayException(
                AiGatewayException::CODE_PROVIDER_CONFIG_ERROR,
                'Класс провайдера «' . $name . '» не реализует AiGatewayProviderInterface.',
                0,
                [],
                $name
            );
        }

        $providerDefinition = $definition;
        unset($providerDefinition['_api_key_source']);

        try {
            /** @var AiGatewayProviderInterface $provider */
            $provider = new $class($providerDefinition);
        } catch (\Throwable $e) {
            throw new AiGatewayException(
                AiGatewayException::CODE_PROVIDER_CONFIG_ERROR,
                'Не удалось создать провайдера «' . $name . '»: ' . $e->getMessage(),
                0,
                [],
                $name,
                $e
            );
        }

        return $provider;
    }

    private function env(string $name): ?string
    {
        if ($this->environment !== null) {
            if (!array_key_exists($name, $this->environment)) {
                return null;
            }
            $value = $this->environment[$name];
            if ($value === null || $value === false) {
                return null;
            }
            $value = trim((string)$value);

            return $value === '' ? null : $value;
        }

        $value = getenv($name);
        if ($value === false) {
            $value = $_ENV[$name] ?? $_SERVER[$name] ?? null;
        }
        if ($value === null || $value === false) {
            return null;
        }
        $value = trim((string)$value);

        return $value === '' ? null : $value;
    }

    private function envSuffix(string $name): string
    {
        $suffix = preg_replace('/[^A-Za-z0-9]+/', '_', $name) ?? $name;

        return strtoupper(trim($suffix, '_'));
    }

    private static function maskKey(string $key): string
    {
        $key = trim($key);
        if ($key === '') {
            return '—';
        }
        if (mb_strlen($key) <= 4) {
            return '••••';
        }

        return '••••' . mb_substr($key, -4);
    }

    private static function toBool(mixed $value, bool $default): bool
    {
        if (is_bool($value)) {
            return $value;
        }
        if (is_int($value) || is_float($value)) {
            return $value !== 0;
        }
        if (is_string($value)) {
            $normalized = strtolower(trim($value));
            if ($normalized === '') {
                return $default;
            }

            return !in_array($normalized, ['0', 'false', 'no', 'off'], true);
        }

        return $default;
    }
}
