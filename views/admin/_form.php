<?php

use Zloizaya\Yii2AiGateway\models\SystemPrompt;
use yii\bootstrap5\ActiveForm;
use yii\helpers\Html;

/** @var yii\web\View $this */
/** @var SystemPrompt $model */

$form = ActiveForm::begin();
?>
<div class="card mb-4">
    <div class="card-body">
        <div class="row g-3">
            <div class="col-12">
                <?= $form->field($model, 'name')->textInput(['maxlength' => true]) ?>
            </div>
            <div class="col-12">
                <?= $form->field($model, 'content')->textarea(['rows' => 12])->hint('Текст системной инструкции для модели.') ?>
            </div>
            <div class="col-md-6">
                <?= $form->field($model, 'is_active')->checkbox()->hint('Неактивный промпт не используется по умолчанию.') ?>
            </div>
            <div class="col-md-6">
                <?= $form->field($model, 'is_default')->checkbox()->hint('Промпт по умолчанию применяется, если в запросе не задан другой.') ?>
            </div>
        </div>
    </div>
</div>
<div class="d-flex gap-2">
    <?= Html::a('Отмена', ['prompts'], ['class' => 'btn btn-outline-secondary']) ?>
    <?= Html::submitButton('<i class="fas fa-save"></i> Сохранить', ['class' => 'btn btn-success']) ?>
</div>
<?php ActiveForm::end(); ?>
