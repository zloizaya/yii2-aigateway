<?php

declare(strict_types=1);

namespace Zloizaya\Yii2AiGateway\models;

use yii\base\Model;
use yii\data\ActiveDataProvider;
use yii\db\ActiveQuery;

/**
 * Поисковая модель журнала запросов: фильтры provider/model/status/dateFrom/dateTo
 * и суммарные показатели по выборке.
 */
class RequestLogSearch extends RequestLog
{
    public ?string $dateFrom = null;
    public ?string $dateTo = null;

    public function rules(): array
    {
        return [
            [['id', 'system_prompt_id', 'user_id'], 'integer'],
            [['provider', 'model', 'status', 'error_code', 'finish_reason'], 'string'],
            [['status'], 'in', 'range' => array_keys(RequestLog::getStatusOptions()), 'skipOnEmpty' => true],
            [['dateFrom', 'dateTo'], 'date', 'format' => 'php:Y-m-d', 'skipOnEmpty' => true],
        ];
    }

    public function scenarios(): array
    {
        return Model::scenarios();
    }

    public function attributeLabels(): array
    {
        return array_merge(parent::attributeLabels(), [
            'dateFrom' => 'Дата с',
            'dateTo' => 'Дата по',
        ]);
    }

    public function hasActiveFilters(): bool
    {
        foreach (['provider', 'model', 'status', 'dateFrom', 'dateTo'] as $attribute) {
            if ((string)$this->$attribute !== '') {
                return true;
            }
        }

        return false;
    }

    /**
     * @param array<string, mixed> $params
     */
    public function search(array $params): ActiveDataProvider
    {
        $query = RequestLog::find();

        $dataProvider = new ActiveDataProvider([
            'query' => $query,
            'pagination' => ['pageSize' => 50],
            'sort' => [
                'defaultOrder' => ['id' => SORT_DESC],
            ],
        ]);

        $this->load($params);
        if (!$this->validate()) {
            $query->andWhere('1 = 0');

            return $dataProvider;
        }

        $this->applyFilters($query);

        return $dataProvider;
    }

    /**
     * Суммарные токены и стоимость по тем же фильтрам.
     *
     * @param array<string, mixed> $params
     * @return array{requests: int, prompt_tokens: int, completion_tokens: int, total_tokens: int, cost_rub: float}
     */
    public function summary(array $params): array
    {
        $empty = [
            'requests' => 0,
            'prompt_tokens' => 0,
            'completion_tokens' => 0,
            'total_tokens' => 0,
            'cost_rub' => 0.0,
        ];

        $this->load($params);
        if (!$this->validate()) {
            return $empty;
        }

        $query = RequestLog::find()
            ->select([
                'COUNT(*) AS cnt',
                'COALESCE(SUM(prompt_tokens), 0) AS prompt_tokens',
                'COALESCE(SUM(completion_tokens), 0) AS completion_tokens',
                'COALESCE(SUM(total_tokens), 0) AS total_tokens',
                'COALESCE(SUM(cost_rub), 0) AS cost_rub',
            ])
            ->asArray();
        $this->applyFilters($query);

        $row = $query->one();
        if (!is_array($row)) {
            return $empty;
        }

        return [
            'requests' => (int)($row['cnt'] ?? 0),
            'prompt_tokens' => (int)($row['prompt_tokens'] ?? 0),
            'completion_tokens' => (int)($row['completion_tokens'] ?? 0),
            'total_tokens' => (int)($row['total_tokens'] ?? 0),
            'cost_rub' => (float)($row['cost_rub'] ?? 0),
        ];
    }

    private function applyFilters(ActiveQuery $query): void
    {
        if (trim((string)$this->provider) !== '') {
            $query->andWhere(['provider' => trim((string)$this->provider)]);
        }
        if (trim((string)$this->status) !== '') {
            $query->andWhere(['status' => trim((string)$this->status)]);
        }
        if (trim((string)$this->model) !== '') {
            $query->andWhere(['like', 'model', trim((string)$this->model)]);
        }
        if ($this->dateFrom !== null && $this->dateFrom !== '') {
            $from = strtotime($this->dateFrom . ' 00:00:00');
            if ($from !== false) {
                $query->andWhere(['>=', 'created_at', $from]);
            }
        }
        if ($this->dateTo !== null && $this->dateTo !== '') {
            $to = strtotime($this->dateTo . ' 23:59:59');
            if ($to !== false) {
                $query->andWhere(['<=', 'created_at', $to]);
            }
        }
    }
}
