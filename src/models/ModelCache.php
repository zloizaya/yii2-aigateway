<?php

declare(strict_types=1);

namespace Zloizaya\Yii2AiGateway\models;

use Zloizaya\Yii2AiGateway\services\CostCalculator;
use yii\db\ActiveRecord;

/**
 * Кэш каталога моделей провайдера.
 *
 * @property int $id
 * @property string $provider
 * @property string $model_id
 * @property string|null $name
 * @property string|null $pricing_json
 * @property int|null $context_length
 * @property int|null $updated_at
 */
class ModelCache extends ActiveRecord
{
    public static function tableName(): string
    {
        return '{{%ai_model_cache}}';
    }

    public function rules(): array
    {
        return [
            [['provider', 'model_id'], 'required'],
            [['provider'], 'string', 'max' => 64],
            [['model_id', 'name'], 'string', 'max' => 255],
            [['pricing_json'], 'string'],
            [['context_length', 'updated_at'], 'integer'],
        ];
    }

    public function attributeLabels(): array
    {
        return [
            'id' => 'ID',
            'provider' => 'Провайдер',
            'model_id' => 'ID модели',
            'name' => 'Название',
            'pricing_json' => 'Цены',
            'context_length' => 'Контекст',
            'updated_at' => 'Обновлено',
        ];
    }

    public function beforeSave($insert): bool
    {
        if (!parent::beforeSave($insert)) {
            return false;
        }
        if ($this->updated_at === null) {
            $this->updated_at = time();
        }

        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function getPricingData(): array
    {
        return (new CostCalculator())->parsePricingJson($this->pricing_json);
    }

    public function getPricingText(): string
    {
        $pricing = $this->getPricingData();
        if ($pricing === []) {
            return '—';
        }

        $calculator = new CostCalculator();
        [$in, $out] = $calculator->extractPrices($pricing);
        if ($in === 0.0 && $out === 0.0) {
            return '—';
        }

        return 'вход ' . self::formatPrice($in) . ' / выход ' . self::formatPrice($out) . ' ₽ за 1 млн';
    }

    public function getContextLabel(): string
    {
        if ($this->context_length === null || (int)$this->context_length <= 0) {
            return '—';
        }

        return number_format((int)$this->context_length, 0, ',', ' ') . ' токенов';
    }

    public function getUpdatedAtLabel(): string
    {
        return $this->updated_at !== null ? date('d.m.Y H:i', (int)$this->updated_at) : '—';
    }

    /**
     * Возвращает pricing_json модели из кэша или null (без падения без БД).
     */
    public static function findPricingJson(string $provider, string $model): ?string
    {
        try {
            $row = static::find()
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

    private static function formatPrice(float $value): string
    {
        $formatted = number_format($value, 4, ',', ' ');
        $formatted = rtrim(rtrim($formatted, '0'), ',');

        return $formatted === '' ? '0' : $formatted;
    }
}
