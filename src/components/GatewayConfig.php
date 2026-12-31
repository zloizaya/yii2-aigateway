<?php

declare(strict_types=1);

namespace Zloizaya\Yii2AiGateway\components;

use Yii;
use yii\base\InvalidConfigException;
use Zloizaya\Yii2AiGateway\Module;

/**
 * Единый загрузчик конфигурации ИИ-шлюза.
 *
 * Источники (по возрастанию приоритета):
 * 1. встроенные значения по умолчанию;
 * 2. файл провайдеров (параметр `configPath` компонента шлюза);
 * 3. inline-массив `config` компонента шлюза;
 * 4. секция `params['aigateway']` приложения.
 */
final class GatewayConfig
{
    /**
     * Встроенные значения по умолчанию.
     *
     * @var array<string, mixed>
     */
    public const DEFAULTS = [
        'default_provider' => '',
        'default_model' => '',
        'default_max_tokens' => 1024,
        'default_temperature' => 0.7,
        'catalog_ttl' => 86400,
        'log_retention_days' => 90,
        'balance_cache_ttl' => 60,
        'http' => [
            'timeout' => 30,
            'retries' => 1,
            'retry_delay_ms' => 500,
            'ssl_verify' => true,
            'log_enabled' => true,
        ],
        'providers' => [],
    ];

    /**
     * Ключи настроек, хранящихся в {{%ai_setting}} с fallback на конфиг.
     *
     * @var array<int, string>
     */
    private const SETTING_KEYS = [
        'default_provider',
        'default_model',
        'default_max_tokens',
        'default_temperature',
        'catalog_ttl',
        'log_retention_days',
        'balance_cache_ttl',
    ];

    /**
     * @param array<string, mixed> $config
     * @param array<string, mixed> $params
     */
    private function __construct(
        private array $config,
        private array $params
    ) {
    }

    /**
     * Конфигурация для текущего приложения.
     *
     * Если путь и inline-конфиг не заданы явно, берёт их из компонента
     * `aigateway`, зарегистрированного в приложении.
     *
     * @param array<string, mixed> $inlineConfig
     */
    public static function forApplication(?string $configPath = null, array $inlineConfig = []): self
    {
        $params = [];
        if (Yii::$app !== null && Yii::$app->has('params')) {
            $params = (array)(Yii::$app->params['aigateway'] ?? []);
        }

        if ($configPath === null && $inlineConfig === [] && Yii::$app !== null) {
            $componentId = 'aigateway';
            if (Yii::$app->hasModule('aigateway')) {
                $module = Yii::$app->getModule('aigateway');
                if ($module instanceof Module && trim($module->gatewayComponent) !== '') {
                    $componentId = trim($module->gatewayComponent);
                }
            }
            if (Yii::$app->has($componentId)) {
                $component = Yii::$app->get($componentId);
                if ($component instanceof AiGateway) {
                    $configPath = $component->configPath;
                    $inlineConfig = $component->config;
                }
            }
        }

        return self::fromSources($configPath, $inlineConfig, $params);
    }

    /**
     * @param array<string, mixed> $inlineConfig
     * @param array<string, mixed>|null $params
     */
    public static function fromSources(?string $configPath, array $inlineConfig = [], ?array $params = null): self
    {
        $config = self::DEFAULTS;

        if ($configPath !== null && trim($configPath) !== '') {
            $resolved = self::resolvePath(trim($configPath));
            if (!is_file($resolved)) {
                throw new InvalidConfigException('Файл конфигурации ИИ-шлюза не найден: ' . $configPath);
            }
            $loaded = require $resolved;
            if (!is_array($loaded)) {
                throw new InvalidConfigException('Файл конфигурации ИИ-шлюза должен возвращать массив: ' . $configPath);
            }
            $config = array_replace_recursive($config, $loaded);
        }

        if ($inlineConfig !== []) {
            $config = array_replace_recursive($config, $inlineConfig);
        }

        return new self($config, $params ?? []);
    }

    /**
     * @return array<string, mixed>
     */
    public function config(): array
    {
        return $this->config;
    }

    /**
     * @return array<string, mixed>
     */
    public function params(): array
    {
        return $this->params;
    }

    /**
     * Значения по умолчанию для настроек модуля (строковые, как в БД).
     *
     * @return array<string, string>
     */
    public function settingsDefaults(): array
    {
        $result = [];
        foreach (self::SETTING_KEYS as $key) {
            $value = $this->config[$key] ?? self::DEFAULTS[$key];
            if (
                array_key_exists($key, $this->params)
                && $this->params[$key] !== null
                && trim((string)$this->params[$key]) !== ''
            ) {
                $value = $this->params[$key];
            }
            $result[$key] = trim((string)$value);
        }

        return $result;
    }

    private static function resolvePath(string $path): string
    {
        if (str_starts_with($path, '@')) {
            if (Yii::$app === null) {
                return $path;
            }

            return Yii::getAlias($path);
        }

        return $path;
    }
}
