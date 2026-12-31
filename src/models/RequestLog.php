<?php

declare(strict_types=1);

namespace Zloizaya\Yii2AiGateway\models;

use yii\db\ActiveRecord;

/**
 * Журнал запросов к ИИ-шлюзу.
 *
 * @property int $id
 * @property string $provider
 * @property string $model
 * @property int|null $system_prompt_id
 * @property int $prompt_tokens
 * @property int $completion_tokens
 * @property int $total_tokens
 * @property string|float $cost_rub
 * @property string|null $finish_reason
 * @property string $status
 * @property string|null $error_code
 * @property int $duration_ms
 * @property int|null $created_at
 * @property int|null $user_id
 */
class RequestLog extends ActiveRecord
{
    public const STATUS_SUCCESS = 'success';
    public const STATUS_ERROR = 'error';

    public static function tableName(): string
    {
        return '{{%ai_request_log}}';
    }

    public function rules(): array
    {
        return [
            [['provider', 'model', 'status'], 'required'],
            [['provider'], 'string', 'max' => 64],
            [['model'], 'string', 'max' => 255],
            [['status'], 'string', 'max' => 32],
            [['status'], 'in', 'range' => array_keys(self::getStatusOptions())],
            [['system_prompt_id', 'prompt_tokens', 'completion_tokens', 'total_tokens', 'duration_ms', 'created_at', 'user_id'], 'integer'],
            [['prompt_tokens', 'completion_tokens', 'total_tokens', 'duration_ms'], 'default', 'value' => 0],
            [['cost_rub'], 'number', 'min' => 0],
            [['cost_rub'], 'default', 'value' => 0],
            [['finish_reason'], 'string', 'max' => 64],
            [['error_code'], 'string', 'max' => 64],
            [['user_id'], 'default', 'value' => null],
        ];
    }

    public function attributeLabels(): array
    {
        return [
            'id' => 'ID',
            'provider' => 'Провайдер',
            'model' => 'Модель',
            'system_prompt_id' => 'Системный промпт',
            'prompt_tokens' => 'Токены запроса',
            'completion_tokens' => 'Токены ответа',
            'total_tokens' => 'Всего токенов',
            'cost_rub' => 'Стоимость, ₽',
            'finish_reason' => 'Завершение',
            'status' => 'Статус',
            'error_code' => 'Код ошибки',
            'duration_ms' => 'Длительность, мс',
            'created_at' => 'Дата',
            'user_id' => 'Пользователь',
        ];
    }

    public function beforeSave($insert): bool
    {
        if (!parent::beforeSave($insert)) {
            return false;
        }
        if ($this->created_at === null) {
            $this->created_at = time();
        }

        return true;
    }

    /**
     * @return array<string, string>
     */
    public static function getStatusOptions(): array
    {
        return [
            self::STATUS_SUCCESS => 'Успешно',
            self::STATUS_ERROR => 'Ошибка',
        ];
    }

    public function getStatusLabel(): string
    {
        return self::getStatusOptions()[$this->status] ?? (string)$this->status;
    }

    public function getStatusBadgeClass(): string
    {
        return $this->status === self::STATUS_SUCCESS ? 'bg-success' : 'bg-danger';
    }

    public function getCreatedAtLabel(): string
    {
        return $this->created_at !== null ? date('d.m.Y H:i:s', (int)$this->created_at) : '—';
    }

    public function getCostLabel(): string
    {
        return number_format((float)$this->cost_rub, 4, ',', ' ') . ' ₽';
    }

    public function getTokensLabel(): string
    {
        return (int)$this->prompt_tokens . ' / ' . (int)$this->completion_tokens . ' / ' . (int)$this->total_tokens;
    }

    public function getDurationLabel(): string
    {
        return (int)$this->duration_ms . ' мс';
    }

    public function getFinishReasonLabel(): string
    {
        return $this->finish_reason !== null && $this->finish_reason !== '' ? $this->finish_reason : '—';
    }

    /**
     * Удаляет записи старше указанного количества дней.
     *
     * @return int Количество удалённых строк
     */
    public static function purgeOlderThan(int $days): int
    {
        $days = max(1, $days);
        $cutoff = time() - $days * 86400;

        return static::deleteAll(['<', 'created_at', $cutoff]);
    }
}
