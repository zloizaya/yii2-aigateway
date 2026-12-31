<?php

use Zloizaya\Yii2AiGateway\models\RequestLog;
use Zloizaya\Yii2AiGateway\models\RequestLogSearch;
use yii\grid\GridView;
use yii\helpers\Html;

/** @var yii\web\View $this */
/** @var RequestLogSearch $searchModel */
/** @var yii\data\ActiveDataProvider $dataProvider */
/** @var array<string, string> $providerOptions */
/** @var array<string, string> $statusOptions */
/** @var array<int, array{label: string, value: string}> $summaryCards */
/** @var bool $hasActiveFilters */
/** @var array $tabs */

$this->title = 'Журнал запросов';
$this->params['breadcrumbs'][] = ['label' => 'ИИ-шлюз', 'url' => ['prompts']];
$this->params['breadcrumbs'][] = ['label' => $this->title, 'template' => '<li class="breadcrumb-item active">{link}</li>'];
?>
<div class="custom-container">
    <div class="row">
        <div class="col-12">
            <div class="mb-4">
                <h1 class="mb-3 h2"><?= Html::encode($this->title) ?></h1>
                <?= $this->render('_breadcrumbs') ?>
            </div>
            <?= $this->render('_tabs', ['tabs' => $tabs]) ?>

            <div class="row g-3 mb-4">
                <?php foreach ($summaryCards as $card): ?>
                    <div class="col-6 col-md-4 col-xl">
                        <div class="card h-100">
                            <div class="card-body py-3">
                                <div class="text-muted small mb-1"><?= Html::encode($card['label']) ?></div>
                                <div class="h5 mb-0"><?= Html::encode($card['value']) ?></div>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>

            <div class="card card-lg mb-4">
                <div class="card-body py-3">
                    <?= Html::beginForm(['logs'], 'get', ['class' => 'row g-2 align-items-end']) ?>
                        <div class="col-12 col-md-3 col-xl-2">
                            <?= Html::label('Провайдер', 'ai-log-provider', ['class' => 'form-label small text-muted mb-1']) ?>
                            <?= Html::activeDropDownList($searchModel, 'provider', $providerOptions, [
                                'id' => 'ai-log-provider',
                                'class' => 'form-select form-select-sm',
                                'prompt' => 'Все провайдеры',
                            ]) ?>
                        </div>
                        <div class="col-12 col-md-3 col-xl-2">
                            <?= Html::label('Модель', 'ai-log-model', ['class' => 'form-label small text-muted mb-1']) ?>
                            <?= Html::activeTextInput($searchModel, 'model', [
                                'id' => 'ai-log-model',
                                'class' => 'form-control form-control-sm',
                                'placeholder' => 'Фрагмент ID модели',
                            ]) ?>
                        </div>
                        <div class="col-12 col-md-3 col-xl-2">
                            <?= Html::label('Статус', 'ai-log-status', ['class' => 'form-label small text-muted mb-1']) ?>
                            <?= Html::activeDropDownList($searchModel, 'status', $statusOptions, [
                                'id' => 'ai-log-status',
                                'class' => 'form-select form-select-sm',
                                'prompt' => 'Все статусы',
                            ]) ?>
                        </div>
                        <div class="col-6 col-md-3 col-xl-2">
                            <?= Html::label('Дата с', 'ai-log-date-from', ['class' => 'form-label small text-muted mb-1']) ?>
                            <?= Html::activeInput('date', $searchModel, 'dateFrom', [
                                'id' => 'ai-log-date-from',
                                'class' => 'form-control form-control-sm',
                            ]) ?>
                        </div>
                        <div class="col-6 col-md-3 col-xl-2">
                            <?= Html::label('Дата по', 'ai-log-date-to', ['class' => 'form-label small text-muted mb-1']) ?>
                            <?= Html::activeInput('date', $searchModel, 'dateTo', [
                                'id' => 'ai-log-date-to',
                                'class' => 'form-control form-control-sm',
                            ]) ?>
                        </div>
                        <div class="col-12 col-xl-2 d-flex gap-2">
                            <?= Html::submitButton('Найти', ['class' => 'btn btn-sm btn-dark']) ?>
                            <?= Html::a('Сбросить', ['logs'], ['class' => 'btn btn-sm btn-outline-secondary']) ?>
                        </div>
                    <?= Html::endForm() ?>
                </div>
            </div>

            <div class="card card-lg">
                <div class="table-responsive">
                    <?= GridView::widget([
                        'dataProvider' => $dataProvider,
                        'layout' => "{items}\n{pager}",
                        'tableOptions' => ['class' => 'table text-nowrap mb-0 table-centered table-hover'],
                        'emptyText' => $hasActiveFilters ? 'По выбранным фильтрам записей нет.' : 'Журнал запросов пока пуст.',
                        'columns' => [
                            ['attribute' => 'id', 'options' => ['width' => 70]],
                            [
                                'attribute' => 'created_at',
                                'label' => 'Дата',
                                'value' => static fn (RequestLog $model): string => $model->getCreatedAtLabel(),
                            ],
                            'provider',
                            'model',
                            [
                                'attribute' => 'system_prompt_id',
                                'label' => 'Промпт',
                                'value' => static fn (RequestLog $model): string => $model->system_prompt_id !== null ? '#' . $model->system_prompt_id : '—',
                            ],
                            [
                                'attribute' => 'total_tokens',
                                'label' => 'Токены (запрос / ответ / всего)',
                                'value' => static fn (RequestLog $model): string => $model->getTokensLabel(),
                            ],
                            [
                                'attribute' => 'cost_rub',
                                'label' => 'Стоимость',
                                'value' => static fn (RequestLog $model): string => $model->getCostLabel(),
                            ],
                            [
                                'attribute' => 'finish_reason',
                                'label' => 'Завершение',
                                'value' => static fn (RequestLog $model): string => $model->getFinishReasonLabel(),
                            ],
                            [
                                'attribute' => 'status',
                                'label' => 'Статус',
                                'format' => 'raw',
                                'value' => static fn (RequestLog $model): string => Html::tag(
                                    'span',
                                    Html::encode($model->getStatusLabel()),
                                    ['class' => 'badge ' . $model->getStatusBadgeClass()]
                                ),
                            ],
                            [
                                'attribute' => 'error_code',
                                'label' => 'Код ошибки',
                                'value' => static fn (RequestLog $model): string => $model->error_code ?? '—',
                            ],
                            [
                                'attribute' => 'duration_ms',
                                'label' => 'Длительность',
                                'value' => static fn (RequestLog $model): string => $model->getDurationLabel(),
                            ],
                        ],
                    ]) ?>
                </div>
            </div>
        </div>
    </div>
</div>
