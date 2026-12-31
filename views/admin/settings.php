<?php

use Zloizaya\Yii2AiGateway\models\ProviderOverrideForm;
use Zloizaya\Yii2AiGateway\models\SettingsForm;
use yii\bootstrap5\ActiveForm;
use yii\helpers\Html;

/** @var yii\web\View $this */
/** @var SettingsForm $settingsForm */
/** @var array<string, ProviderOverrideForm> $providerForms */
/** @var array<string, array{mask: string, source: string, sourceLabel: string, configured: bool}> $keyInfos */
/** @var array<string, string> $providerOptions */
/** @var array $tabs */

$this->title = 'Настройки ИИ-шлюза';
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

            <?php $form = ActiveForm::begin(); ?>
                <div class="card card-lg mb-4">
                    <div class="card-header">
                        <h2 class="card-title h5 mb-0">Основные настройки</h2>
                    </div>
                    <div class="card-body">
                        <div class="row g-3">
                            <div class="col-md-6">
                                <?= $form->field($settingsForm, 'default_provider')->dropDownList($providerOptions, ['prompt' => '— выберите —']) ?>
                            </div>
                            <div class="col-md-6">
                                <?= $form->field($settingsForm, 'default_model')->textInput(['maxlength' => true])->hint('Пусто — модель задаётся провайдером или в запросе.') ?>
                            </div>
                            <div class="col-md-3">
                                <?= $form->field($settingsForm, 'default_max_tokens')->textInput(['type' => 'number', 'min' => 1, 'max' => 32768]) ?>
                            </div>
                            <div class="col-md-3">
                                <?= $form->field($settingsForm, 'default_temperature')->textInput(['type' => 'number', 'step' => '0.05', 'min' => 0, 'max' => 2]) ?>
                            </div>
                            <div class="col-md-3">
                                <?= $form->field($settingsForm, 'catalog_ttl')->textInput(['type' => 'number', 'min' => 0]) ?>
                            </div>
                            <div class="col-md-3">
                                <?= $form->field($settingsForm, 'log_retention_days')->textInput(['type' => 'number', 'min' => 1, 'max' => 3650]) ?>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="card card-lg mb-4">
                    <div class="card-header">
                        <h2 class="card-title h5 mb-0">Провайдеры</h2>
                    </div>
                    <div class="card-body">
                        <p class="text-muted small">
                            API-ключи в базе данных не хранятся: задайте их в <code>.env</code> как
                            <code>AIGATEWAY_&lt;PROVIDER&gt;_API_KEY</code> или <code>AIGATEWAY_API_KEY</code>.
                            Здесь можно изменить только несекретные параметры провайдера.
                        </p>
                        <?php foreach ($providerForms as $name => $providerForm): ?>
                            <?php $keyInfo = $keyInfos[$name] ?? ['mask' => '—', 'source' => 'none', 'sourceLabel' => 'не задан', 'configured' => false]; ?>
                            <div class="border-top border-dashed py-4">
                                <div class="d-flex flex-wrap justify-content-between align-items-center mb-3">
                                    <h3 class="h6 mb-0"><?= Html::encode($providerForm->label !== '' ? $providerForm->label : (string)$name) ?> <span class="text-muted">(<?= Html::encode((string)$name) ?>)</span></h3>
                                    <div class="small">
                                        <span class="text-muted">API-ключ:</span>
                                        <span class="badge bg-<?= $keyInfo['configured'] ? 'success' : 'secondary' ?>"><?= Html::encode($keyInfo['mask']) ?></span>
                                        <span class="text-muted">источник: <?= Html::encode($keyInfo['sourceLabel']) ?></span>
                                    </div>
                                </div>
                                <div class="row g-3">
                                    <div class="col-md-6">
                                        <?= $form->field($providerForm, 'base_url')->textInput(['maxlength' => true]) ?>
                                    </div>
                                    <div class="col-md-3">
                                        <?= $form->field($providerForm, 'enabled')->checkbox() ?>
                                    </div>
                                    <div class="col-md-3">
                                        <?= $form->field($providerForm, 'supports_embeddings')->checkbox() ?>
                                    </div>
                                    <div class="col-12">
                                        <?= $form->field($providerForm, 'extra_json')->textarea(['rows' => 3, 'placeholder' => '{"X-Custom-Header": "value"}'])->hint('JSON-объект с дополнительными HTTP-заголовками (необязательно).') ?>
                                    </div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>

                <div class="d-flex gap-2">
                    <?= Html::submitButton('<i class="fas fa-save"></i> Сохранить', ['class' => 'btn btn-success']) ?>
                </div>
            <?php ActiveForm::end(); ?>
        </div>
    </div>
</div>
