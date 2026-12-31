<?php

declare(strict_types=1);

define('YII_ENV', 'test');
defined('YII_DEBUG') or define('YII_DEBUG', true);

require __DIR__ . '/../vendor/autoload.php';
require __DIR__ . '/../vendor/yiisoft/yii2/Yii.php';

new yii\console\Application([
    'id' => 'yii2-aigateway-tests',
    'basePath' => dirname(__DIR__),
    'components' => [
        'cache' => [
            'class' => yii\caching\ArrayCache::class,
        ],
    ],
    'params' => [
        'aigateway' => [],
    ],
]);
