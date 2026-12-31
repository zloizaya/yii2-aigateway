<?php

declare(strict_types=1);

namespace Zloizaya\Yii2AiGateway\models;

use yii\db\ActiveRecord;
use Zloizaya\Yii2AiGateway\components\GatewayConfig;

/**
 * Внутримодульные настройки ИИ-шлюза (key/value).
 *
 * Ключи API здесь не хранятся. Если строки нет или БД недоступна,
 * значения берутся из конфигурации шлюза и params['aigateway'].
 *
 * @property int $id
 * @property string $name
 * @property string|null $value
 * @property int|null $updated_at
 */
class Setting extends ActiveRecord
{
    public const KEY_DEFAULT_PROVIDER = 'default_provider';
    public const KEY_DEFAULT_MODEL = 'default_model';
    public const KEY_DEFAULT_MAX_TOKENS = 'default_max_tokens';
    public const KEY_DEFAULT_TEMPERATURE = 'default_temperature';
    public const KEY_CATALOG_TTL = 'catalog_ttl';
    public const KEY_LOG_RETENTION_DAYS = 'log_retention_days';
    public const KEY_BALANCE_CACHE_TTL = 'balance_cache_ttl';

    public static function tableName(): string
    {
        return '{{%ai_setting}}';
    }

    public function rules(): array
    {
        return [
            [['name'], 'required'],
            [['name'], 'string', 'max' => 64],
            [['name'], 'unique'],
            [['value'], 'string'],
            [['updated_at'], 'integer'],
        ];
    }

    public function attributeLabels(): array
    {
        return [
            'name' => 'Ключ',
            'value' => 'Значение',
            'updated_at' => 'Обновлено',
        ];
    }

    public function beforeSave($insert): bool
    {
        if (!parent::beforeSave($insert)) {
            return false;
        }
        $this->updated_at = time();

        return true;
    }

    /**
     * Значения по умолчанию из конфигурации шлюза и params['aigateway'].
     *
     * @return array<string, string>
     */
    public static function defaults(): array
    {
        return GatewayConfig::forApplication()->settingsDefaults();
    }

    /**
     * Сохранённые в БД значения (без fallback).
     *
     * @return array<string, string>
     */
    public static function getStoredValues(): array
    {
        try {
            $rows = static::find()->select(['name', 'value'])->asArray()->all();
        } catch (\Throwable) {
            return [];
        }

        $result = [];
        foreach ($rows as $row) {
            if (!is_array($row) || !isset($row['name'])) {
                continue;
            }
            $result[(string)$row['name']] = $row['value'] !== null ? (string)$row['value'] : '';
        }

        return $result;
    }

    /**
     * Все настройки: дефолты, перекрытые сохранёнными значениями.
     *
     * @return array<string, string>
     */
    public static function getAllValues(): array
    {
        return array_merge(self::defaults(), self::getStoredValues());
    }

    /**
     * Значение настройки; пустое/отсутствующее — fallback из defaults.
     */
    public static function get(string $name, ?string $default = null): string
    {
        $stored = self::getStoredValues();
        if (array_key_exists($name, $stored) && trim($stored[$name]) !== '') {
            return $stored[$name];
        }

        $defaults = self::defaults();
        if (array_key_exists($name, $defaults) && trim($defaults[$name]) !== '') {
            return $defaults[$name];
        }

        return $default ?? '';
    }

    public static function getInt(string $name, ?int $default = null): int
    {
        $value = self::get($name, $default !== null ? (string)$default : null);
        if (!is_numeric($value)) {
            if ($default !== null) {
                return $default;
            }
            $defaults = self::defaults();

            return isset($defaults[$name]) && is_numeric($defaults[$name]) ? (int)$defaults[$name] : 0;
        }

        return (int)$value;
    }

    public static function getFloat(string $name, ?float $default = null): float
    {
        $value = self::get($name, $default !== null ? (string)$default : null);
        if (!is_numeric($value)) {
            if ($default !== null) {
                return $default;
            }
            $defaults = self::defaults();

            return isset($defaults[$name]) && is_numeric($defaults[$name]) ? (float)$defaults[$name] : 0.0;
        }

        return (float)$value;
    }

    /**
     * Сохраняет значение настройки (upsert по name).
     */
    public static function setValue(string $name, ?string $value): bool
    {
        try {
            $model = static::findOne(['name' => $name]);
            if ($model === null) {
                $model = new self();
                $model->name = $name;
            }
            $model->value = $value;
            $model->updated_at = time();

            return $model->save(false);
        } catch (\Throwable) {
            return false;
        }
    }

    /**
     * @param array<string, mixed> $values
     */
    public static function setMany(array $values): bool
    {
        $ok = true;
        foreach ($values as $name => $value) {
            $name = (string)$name;
            if ($name === '') {
                continue;
            }
            $stringValue = $value === null ? null : (string)$value;
            if (!self::setValue($name, $stringValue)) {
                $ok = false;
            }
        }

        return $ok;
    }
}
