<?php

use yii\widgets\Breadcrumbs;

/** @var yii\web\View $this */
?>
<nav aria-label="breadcrumb">
    <?= Breadcrumbs::widget([
        'options' => ['class' => 'breadcrumb'],
        'homeLink' => ['label' => 'Главная', 'url' => '/', 'title' => 'Главная'],
        'tag' => 'ol',
        'itemTemplate' => '<li class="breadcrumb-item">{link}</li>',
        'links' => $this->params['breadcrumbs'] ?? [],
    ]) ?>
</nav>
