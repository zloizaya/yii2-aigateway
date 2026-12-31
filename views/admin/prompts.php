<?php

use Zloizaya\Yii2AiGateway\models\SystemPrompt;
use yii\grid\GridView;
use yii\helpers\Html;
use yii\helpers\Url;

/** @var yii\web\View $this */
/** @var yii\data\ActiveDataProvider $dataProvider */
/** @var array $tabs */

$this->title = 'Системные промпты';
$this->params['breadcrumbs'][] = ['label' => 'ИИ-шлюз', 'url' => ['prompts']];
$this->params['breadcrumbs'][] = ['label' => $this->title, 'template' => '<li class="breadcrumb-item active">{link}</li>'];
?>
<div class="custom-container">
    <div class="row">
        <div class="col-12">
            <div class="mb-8 d-md-flex justify-content-between align-items-center">
                <div>
                    <h1 class="mb-3 h2"><?= Html::encode($this->title) ?></h1>
                    <?= $this->render('_breadcrumbs') ?>
                </div>
                <div class="d-flex flex-wrap gap-2">
                    <?= Html::a('<i class="fas fa-plus"></i> Добавить промпт', Url::to(['prompt-create']), ['class' => 'btn btn-sm btn-dark']) ?>
                </div>
            </div>
            <?= $this->render('_tabs', ['tabs' => $tabs]) ?>
            <div class="card card-lg">
                <div class="table-responsive">
                    <?= GridView::widget([
                        'dataProvider' => $dataProvider,
                        'layout' => "{items}\n{pager}",
                        'tableOptions' => ['class' => 'table text-nowrap mb-0 table-centered table-hover'],
                        'emptyText' => 'Системные промпты ещё не созданы.',
                        'columns' => [
                            ['attribute' => 'id', 'options' => ['width' => 70]],
                            [
                                'attribute' => 'name',
                                'format' => 'raw',
                                'value' => static fn (SystemPrompt $model): string => Html::a(
                                    Html::encode($model->name),
                                    Url::to(['prompt-update', 'id' => $model->id])
                                ),
                            ],
                            [
                                'attribute' => 'content',
                                'label' => 'Промпт',
                                'value' => static fn (SystemPrompt $model): string => $model->getContentPreview(),
                            ],
                            [
                                'attribute' => 'is_active',
                                'label' => 'Активен',
                                'format' => 'raw',
                                'value' => static fn (SystemPrompt $model): string => Html::tag(
                                    'span',
                                    Html::encode($model->getActiveLabel()),
                                    ['class' => 'badge ' . $model->getActiveBadgeClass()]
                                ),
                            ],
                            [
                                'attribute' => 'is_default',
                                'label' => 'По умолчанию',
                                'format' => 'raw',
                                'value' => static fn (SystemPrompt $model): string => Html::tag(
                                    'span',
                                    Html::encode($model->getDefaultLabel()),
                                    ['class' => 'badge ' . $model->getDefaultBadgeClass()]
                                ),
                            ],
                            [
                                'attribute' => 'updated_at',
                                'label' => 'Обновлён',
                                'value' => static fn (SystemPrompt $model): string => $model->getUpdatedAtLabel(),
                            ],
                            [
                                'label' => 'Действия',
                                'format' => 'raw',
                                'value' => static function (SystemPrompt $model): string {
                                    $actions = [
                                        Html::a('Изменить', Url::to(['prompt-update', 'id' => $model->id]), ['class' => 'btn btn-sm btn-outline-primary']),
                                        Html::a($model->getToggleLabel(), Url::to(['prompt-toggle', 'id' => $model->id]), [
                                            'class' => 'btn btn-sm btn-outline-secondary',
                                            'data-method' => 'post',
                                            'data-confirm' => 'Изменить активность промпта?',
                                        ]),
                                    ];
                                    if ((int)$model->is_default !== 1) {
                                        $actions[] = Html::a('По умолчанию', Url::to(['prompt-set-default', 'id' => $model->id]), [
                                            'class' => 'btn btn-sm btn-outline-dark',
                                            'data-method' => 'post',
                                            'data-confirm' => 'Назначить промпт по умолчанию?',
                                        ]);
                                    }
                                    $actions[] = Html::a('Удалить', Url::to(['prompt-delete', 'id' => $model->id]), [
                                        'class' => 'btn btn-sm btn-outline-danger',
                                        'data-method' => 'post',
                                        'data-confirm' => 'Удалить системный промпт?',
                                    ]);

                                    return Html::tag('div', implode(' ', $actions), ['class' => 'd-flex flex-wrap gap-1']);
                                },
                            ],
                        ],
                    ]) ?>
                </div>
            </div>
        </div>
    </div>
</div>
