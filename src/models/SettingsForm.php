<?php

declare(strict_types=1);

namespace Zloizaya\Yii2AiGateway\models;

use yii\base\Model;

/**
 * Форма основных настроек ИИ-шлюза.
 */
class SettingsForm extends Model
{
    public string $default_provider = '';
    public string $default_model = '';
    public string $default_max_tokens = '1024';
    public string $default_temperature = '0.7';
    public string $catalog_ttl = '86400';
    public string $log_retention_days = '90';

    public function rules(): array
    {
        return [
            [['default_provider'], 'required'],
            [['default_provider'], 'string', 'max' => 64],
            [['default_model'], 'string', 'max' => 255],
            [['default_max_tokens'], 'integer', 'min' => 1, 'max' => 32768],
            [['default_temperature'], 'number', 'min' => 0, 'max' => 2],
            [['catalog_ttl'], 'integer', 'min' => 0, 'max' => 31536000],
            [['log_retention_days'], 'integer', 'min' => 1, 'max' => 3650],
            [['default_provider', 'default_model', 'default_max_tokens', 'default_temperature', 'catalog_ttl', 'log_retention_days'], 'trim'],
        ];
    }

    public function attributeLabels(): array
    {
        return [
            'default_provider' => 'Провайдер по умолчанию',
            'default_model' => 'Модель по умолчанию',
            'default_max_tokens' => 'Максимум токенов',
            'default_temperature' => 'Temperature',
            'catalog_ttl' => 'TTL каталога моделей, сек.',
            'log_retention_days' => 'Хранение журнала, дней',
        ];
    }

    /**
     * @param array<string, string> $values
     */
    public function loadFromArray(array $values): void
    {
        foreach (['default_provider', 'default_model', 'default_max_tokens', 'default_temperature', 'catalog_ttl', 'log_retention_days'] as $attribute) {
            if (array_key_exists($attribute, $values)) {
                $this->$attribute = (string)$values[$attribute];
            }
        }
    }

    /**
     * @return array<string, string>
     */
    public function toSettingValues(): array
    {
        return [
            Setting::KEY_DEFAULT_PROVIDER => $this->default_provider,
            Setting::KEY_DEFAULT_MODEL => $this->default_model,
            Setting::KEY_DEFAULT_MAX_TOKENS => $this->default_max_tokens,
            Setting::KEY_DEFAULT_TEMPERATURE => $this->default_temperature,
            Setting::KEY_CATALOG_TTL => $this->catalog_ttl,
            Setting::KEY_LOG_RETENTION_DAYS => $this->log_retention_days,
        ];
    }

    public function save(): bool
    {
        return Setting::setMany($this->toSettingValues());
    }
}
