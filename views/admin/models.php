<?php

use Zloizaya\Yii2AiGateway\models\ModelCache;
use yii\grid\GridView;
use yii\helpers\Html;

/** @var yii\web\View $this */
/** @var string $providerName */
/** @var array<string, mixed>|null $providerInfo */
/** @var array<string, string> $providerOptions */
/** @var yii\data\ActiveDataProvider $dataProvider */
/** @var array $tabs */

$this->title = 'Каталог моделей';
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

            <div class="card card-lg mb-4">
                <div class="card-body">
                    <div class="row g-3 align-items-end">
                        <div class="col-md-8">
                            <?= Html::beginForm(['models'], 'get', ['class' => 'row g-2 align-items-end']) ?>
                                <div class="col-md-7">
                                    <?= Html::label('Провайдер', 'ai-models-provider', ['class' => 'form-label small text-muted mb-1']) ?>
                                    <?= Html::dropDownList('provider', $providerName, $providerOptions, [
                                        'id' => 'ai-models-provider',
                                        'class' => 'form-select',
                                    ]) ?>
                                </div>
                                <div class="col-md-5">
                                    <?= Html::submitButton('Показать', ['class' => 'btn btn-dark w-100']) ?>
                                </div>
                            <?= Html::endForm() ?>
                        </div>
                        <div class="col-md-4">
                            <?= Html::beginForm(['models-refresh'], 'post', ['class' => 'd-flex gap-2 justify-content-md-end']) ?>
                                <?= Html::hiddenInput('provider', $providerName) ?>
                                <?= Html::submitButton('<i class="fas fa-rotate"></i> Обновить каталог', [
                                    'class' => 'btn btn-outline-dark',
                                    'data-confirm' => 'Загрузить актуальный список моделей у провайдера?',
                                ]) ?>
                            <?= Html::endForm() ?>
                        </div>
                    </div>

                    <?php if (is_array($providerInfo)): ?>
                        <div class="border-top border-dashed mt-3 pt-3 small">
                            <div class="row g-3">
                                <div class="col-md-4">
                                    <span class="text-muted">Базовый URL:</span>
                                    <code><?= Html::encode((string)($providerInfo['base_url'] ?? '')) ?></code>
                                </div>
                                <div class="col-md-3">
                                    <span class="text-muted">API-ключ:</span>
                                    <span class="badge bg-secondary"><?= Html::encode((string)($providerInfo['api_key_mask'] ?? '—')) ?></span>
                                    <span class="text-muted">(<?= Html::encode((string)($providerInfo['api_key_source'] ?? 'none')) ?>)</span>
                                </div>
                                <div class="col-md-2">
                                    <span class="text-muted">Включён:</span>
                                    <?= Html::encode(!empty($providerInfo['enabled']) ? 'да' : 'нет') ?>
                                </div>
                                <div class="col-md-3">
                                    <span class="text-muted">Эмбеддинги:</span>
                                    <?= Html::encode(!empty($providerInfo['supports_embeddings']) ? 'да' : 'нет') ?>
                                </div>
                            </div>
                        </div>
                    <?php endif; ?>
                </div>
            </div>

            <div class="card card-lg">
                <div class="table-responsive">
                    <?= GridView::widget([
                        'dataProvider' => $dataProvider,
                        'layout' => "{items}\n{pager}",
                        'tableOptions' => ['class' => 'table text-nowrap mb-0 table-centered table-hover'],
                        'emptyText' => 'Каталог моделей для провайдера пуст. Нажмите «Обновить каталог».',
                        'columns' => [
                            ['attribute' => 'id', 'options' => ['width' => 70]],
                            'model_id',
                            [
                                'attribute' => 'name',
                                'value' => static fn (ModelCache $model): string => (string)($model->name ?? $model->model_id),
                            ],
                            [
                                'attribute' => 'pricing_json',
                                'label' => 'Цены',
                                'value' => static fn (ModelCache $model): string => $model->getPricingText(),
                            ],
                            [
                                'attribute' => 'context_length',
                                'label' => 'Контекст',
                                'value' => static fn (ModelCache $model): string => $model->getContextLabel(),
                            ],
                            [
                                'attribute' => 'updated_at',
                                'label' => 'Обновлено',
                                'value' => static fn (ModelCache $model): string => $model->getUpdatedAtLabel(),
                            ],
                        ],
                    ]) ?>
                </div>
            </div>
        </div>
    </div>
</div>
