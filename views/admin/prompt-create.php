<?php

use Zloizaya\Yii2AiGateway\models\SystemPrompt;
use yii\helpers\Html;

/** @var yii\web\View $this */
/** @var SystemPrompt $model */
/** @var array $tabs */

$this->title = 'Новый системный промпт';
$this->params['breadcrumbs'][] = ['label' => 'ИИ-шлюз', 'url' => ['prompts']];
$this->params['breadcrumbs'][] = ['label' => 'Системные промпты', 'url' => ['prompts']];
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
            <div class="row">
                <div class="col-12">
                    <?= $this->render('_form', ['model' => $model]) ?>
                </div>
            </div>
        </div>
    </div>
</div>
