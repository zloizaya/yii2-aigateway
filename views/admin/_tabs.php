<?php

use yii\helpers\Html;

/** @var array<int, array{label: string, url: array, class: string}> $tabs */
?>
<ul class="nav nav-tabs mb-3">
    <?php foreach ($tabs as $tab): ?>
        <li class="nav-item">
            <?= Html::a(Html::encode($tab['label']), $tab['url'], ['class' => $tab['class']]) ?>
        </li>
    <?php endforeach; ?>
</ul>
