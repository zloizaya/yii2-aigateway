<?php

declare(strict_types=1);

namespace Zloizaya\Yii2AiGateway\components;

use Yii;
use yii\db\Connection;

/**
 * Восстанавливает соединение с БД после длительных внешних запросов.
 *
 * Пока выполняется продолжительный запрос к ИИ-шлюзу, MySQL может
 * разорвать idle-соединение по wait_timeout. Перед работой с БД
 * проверяем соединение и при необходимости переоткрываем его.
 */
final class DatabaseReconnector
{
    public static function ensure(): void
    {
        if (!Yii::$app->has('db')) {
            return;
        }

        try {
            $db = Yii::$app->get('db');
            if (!$db instanceof Connection) {
                return;
            }
            if (!$db->getIsActive()) {
                $db->open();

                return;
            }
            try {
                $db->createCommand('SELECT 1')->queryScalar();
            } catch (\Throwable) {
                $db->close();
                $db->open();
            }
        } catch (\Throwable) {
            // Если БД всё ещё недоступна, ошибку обработает вызывающий код.
        }
    }
}
