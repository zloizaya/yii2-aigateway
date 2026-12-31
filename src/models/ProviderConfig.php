<?php

declare(strict_types=1);

namespace Zloizaya\Yii2AiGateway\models;

use yii\db\ActiveRecord;
use yii\helpers\Json;

/**
 * Несекретные overrides провайдера (без API-ключа).
 *
 * @property int $id
 * @property string $provider
 * @property string|null $base_url
 * @property int $enabled
 * @property int $supports_embeddings
 * @property string|null $extra_json
 * @property int|null $updated_at
 */
class ProviderConfig extends ActiveRecord
{
    public static function tableName(): string
    {
        return '{{%ai_provider_config}}';
    }

    public function rules(): array
    {
        return [
            [['provider'], 'required'],
            [['provider'], 'string', 'max' => 64],
            [['provider'], 'unique'],
            [['base_url'], 'string', 'max' => 500],
            [['enabled', 'supports_embeddings'], 'boolean'],
            [['extra_json'], 'string'],
            [['extra_json'], 'validateExtraJson'],
            [['updated_at'], 'integer'],
        ];
    }

    public function attributeLabels(): array
    {
        return [
            'provider' => 'Провайдер',
            'base_url' => 'Базовый URL',
            'enabled' => 'Включён',
            'supports_embeddings' => 'Эмбеддинги',
            'extra_json' => 'Дополнительные заголовки (JSON)',
            'updated_at' => 'Обновлено',
        ];
    }

    public function validateExtraJson(string $attribute): void
    {
        $value = $this->$attribute;
        if ($value === null || trim((string)$value) === '') {
            return;
        }
        try {
            $decoded = Json::decode((string)$value, true);
        } catch (\Throwable) {
            $this->addError($attribute, 'Некорректный JSON.');

            return;
        }
        if (!is_array($decoded)) {
            $this->addError($attribute, 'Ожидается JSON-объект.');

            return;
        }
        if ($decoded !== [] && array_is_list($decoded)) {
            $this->addError($attribute, 'Ожидается JSON-объект (пары заголовок → значение).');
        }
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
     * Overrides для ProviderRegistry.
     *
     * @return array<string, array<string, mixed>>
     */
    public static function getOverrides(): array
    {
        try {
            /** @var self[] $rows */
            $rows = static::find()->all();
        } catch (\Throwable) {
            return [];
        }

        $result = [];
        foreach ($rows as $row) {
            $extra = [];
            if ($row->extra_json !== null && trim((string)$row->extra_json) !== '') {
                try {
                    $decoded = Json::decode((string)$row->extra_json, true);
                    if (is_array($decoded)) {
                        $extra = $decoded;
                    }
                } catch (\Throwable) {
                    $extra = [];
                }
            }
            $result[(string)$row->provider] = [
                'base_url' => $row->base_url !== null ? (string)$row->base_url : null,
                'enabled' => (bool)$row->enabled,
                'supports_embeddings' => (bool)$row->supports_embeddings,
                'extra_headers' => $extra,
                'extra_json' => $row->extra_json,
            ];
        }

        return $result;
    }

    /**
     * Сырые строки overrides для формы настроек.
     *
     * @return array<string, array<string, mixed>>
     */
    public static function getRawOverrides(): array
    {
        try {
            /** @var self[] $rows */
            $rows = static::find()->all();
        } catch (\Throwable) {
            return [];
        }

        $result = [];
        foreach ($rows as $row) {
            $result[(string)$row->provider] = [
                'base_url' => (string)($row->base_url ?? ''),
                'enabled' => (bool)$row->enabled,
                'supports_embeddings' => (bool)$row->supports_embeddings,
                'extra_json' => (string)($row->extra_json ?? ''),
            ];
        }

        return $result;
    }

    /**
     * Сохраняет несекретные overrides провайдера. Ключ API игнорируется.
     *
     * @param array<string, mixed> $data
     */
    public static function saveOverrides(string $provider, array $data): bool
    {
        try {
            $model = static::findOne(['provider' => $provider]);
            if ($model === null) {
                $model = new self();
                $model->provider = $provider;
            }

            $baseUrl = trim((string)($data['base_url'] ?? ''));
            $model->base_url = $baseUrl !== '' ? $baseUrl : null;
            $model->enabled = !empty($data['enabled']) ? 1 : 0;
            $model->supports_embeddings = !empty($data['supports_embeddings']) ? 1 : 0;
            $extra = $data['extra_json'] ?? null;
            $model->extra_json = is_string($extra) && trim($extra) !== '' ? trim($extra) : null;

            return $model->save();
        } catch (\Throwable) {
            return false;
        }
    }
}
