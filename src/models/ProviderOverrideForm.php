<?php

declare(strict_types=1);

namespace Zloizaya\Yii2AiGateway\models;

use yii\base\Model;
use yii\helpers\Json;

/**
 * Форма несекретных overrides одного провайдера (без поля API-ключа).
 */
class ProviderOverrideForm extends Model
{
    public string $providerName = '';
    public string $label = '';
    public string $base_url = '';
    /** @var bool|int|string */
    public $enabled = 1;
    /** @var bool|int|string */
    public $supports_embeddings = 1;
    public ?string $extra_json = null;
    public string $formKey = 'ProviderOverride';

    public function rules(): array
    {
        return [
            [['base_url'], 'string', 'max' => 500],
            [['base_url'], 'url', 'skipOnEmpty' => true],
            [['enabled', 'supports_embeddings'], 'boolean'],
            [['extra_json'], 'string'],
            [['extra_json'], 'validateExtraJson'],
        ];
    }

    public function attributeLabels(): array
    {
        return [
            'base_url' => 'Базовый URL',
            'enabled' => 'Включён',
            'supports_embeddings' => 'Поддерживает эмбеддинги',
            'extra_json' => 'Дополнительные заголовки (JSON-объект)',
        ];
    }

    /**
     * Имя формы: ProviderOverride[<provider>].
     */
    public function formName(): string
    {
        if ($this->providerName === '') {
            return $this->formKey;
        }

        return $this->formKey . '[' . $this->providerName . ']';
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

    /**
     * @return array<string, mixed>
     */
    public function toSaveData(): array
    {
        $extraJson = $this->extra_json !== null ? trim($this->extra_json) : '';

        return [
            'base_url' => trim($this->base_url),
            'enabled' => (bool)$this->enabled,
            'supports_embeddings' => (bool)$this->supports_embeddings,
            'extra_json' => $extraJson !== '' ? $extraJson : null,
        ];
    }
}
