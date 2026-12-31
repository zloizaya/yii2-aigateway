<?php

declare(strict_types=1);

namespace Zloizaya\Yii2AiGateway\models;

use yii\behaviors\TimestampBehavior;
use yii\db\ActiveRecord;

/**
 * Системный промпт ИИ-шлюза.
 *
 * @property int $id
 * @property string $name
 * @property string $content
 * @property int $is_active
 * @property int $is_default
 * @property int|null $created_at
 * @property int|null $updated_at
 */
class SystemPrompt extends ActiveRecord
{
    public static function tableName(): string
    {
        return '{{%ai_system_prompt}}';
    }

    public function behaviors(): array
    {
        return [
            TimestampBehavior::class,
        ];
    }

    public function rules(): array
    {
        return [
            [['name', 'content'], 'required'],
            [['name'], 'string', 'max' => 255],
            [['content'], 'string'],
            [['is_active', 'is_default'], 'boolean'],
            [['is_active'], 'default', 'value' => 1],
            [['is_default'], 'default', 'value' => 0],
        ];
    }

    public function attributeLabels(): array
    {
        return [
            'id' => 'ID',
            'name' => 'Название',
            'content' => 'Текст промпта',
            'is_active' => 'Активен',
            'is_default' => 'По умолчанию',
            'created_at' => 'Создан',
            'updated_at' => 'Обновлён',
        ];
    }

    public function beforeSave($insert): bool
    {
        if (!parent::beforeSave($insert)) {
            return false;
        }
        if ((int)$this->is_default === 1) {
            $this->is_active = 1;
        }

        return true;
    }

    /**
     * @param array<string, mixed> $changedAttributes
     */
    public function afterSave($insert, $changedAttributes): void
    {
        parent::afterSave($insert, $changedAttributes);
        if ((int)$this->is_default === 1 && (int)$this->id > 0) {
            static::updateAll(
                ['is_default' => 0, 'updated_at' => time()],
                ['and', ['!=', 'id', (int)$this->id], ['is_default' => 1]]
            );
        }
    }

    /**
     * Делает промпт единственным по умолчанию и активным.
     */
    public function makeDefault(): bool
    {
        $this->is_active = 1;
        $this->is_default = 1;

        return $this->save(false);
    }

    /**
     * Переключает активность; выключенный промпт перестаёт быть default.
     */
    public function toggleActive(): bool
    {
        $newState = (int)$this->is_active === 1 ? 0 : 1;
        $this->is_active = $newState;
        if ($newState === 0) {
            $this->is_default = 0;
        }

        return $this->save(false);
    }

    public static function getDefault(): ?self
    {
        return static::find()
            ->where(['is_active' => 1, 'is_default' => 1])
            ->orderBy(['id' => SORT_ASC])
            ->one();
    }

    public function getActiveLabel(): string
    {
        return (int)$this->is_active === 1 ? 'Да' : 'Нет';
    }

    public function getActiveBadgeClass(): string
    {
        return (int)$this->is_active === 1 ? 'bg-success' : 'bg-secondary';
    }

    public function getDefaultLabel(): string
    {
        return (int)$this->is_default === 1 ? 'Да' : 'Нет';
    }

    public function getDefaultBadgeClass(): string
    {
        return (int)$this->is_default === 1 ? 'bg-primary' : 'bg-secondary';
    }

    public function getToggleLabel(): string
    {
        return (int)$this->is_active === 1 ? 'Выключить' : 'Включить';
    }

    public function getContentPreview(): string
    {
        $text = trim(preg_replace('/\s+/u', ' ', (string)$this->content) ?? (string)$this->content);
        if (mb_strlen($text, 'UTF-8') > 120) {
            return mb_substr($text, 0, 120, 'UTF-8') . '…';
        }

        return $text;
    }

    public function getUpdatedAtLabel(): string
    {
        return $this->updated_at !== null ? date('d.m.Y H:i', (int)$this->updated_at) : '—';
    }
}
