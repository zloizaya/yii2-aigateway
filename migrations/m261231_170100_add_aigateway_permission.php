<?php

declare(strict_types=1);

use yii\db\Migration;
use Zloizaya\Yii2AiGateway\Module;

/**
 * Разрешение на управление модулем ИИ-шлюза (по умолчанию aigateway/manage).
 * Идемпотентно. Если authManager не настроен, миграция пропускается.
 */
class m261231_170100_add_aigateway_permission extends Migration
{
    public function safeUp(): bool
    {
        if (!Yii::$app->has('authManager')) {
            $this->stdout("authManager не настроен — разрешение ИИ-шлюза не создано.\n");

            return true;
        }

        [$permissionName, $roleName] = $this->names();
        $auth = Yii::$app->authManager;
        $permission = $auth->getPermission($permissionName);
        if ($permission === null) {
            $permission = $auth->createPermission($permissionName);
            $permission->description = 'Управление ИИ-шлюзом (провайдеры, промпты, журнал, настройки)';
            $auth->add($permission);
        }

        $role = $auth->getRole($roleName);
        if ($role !== null && !$auth->hasChild($role, $permission)) {
            $auth->addChild($role, $permission);
        }

        return true;
    }

    public function safeDown(): bool
    {
        if (!Yii::$app->has('authManager')) {
            return true;
        }

        [$permissionName, $roleName] = $this->names();
        $auth = Yii::$app->authManager;
        $permission = $auth->getPermission($permissionName);
        if ($permission !== null) {
            $role = $auth->getRole($roleName);
            if ($role !== null && $auth->hasChild($role, $permission)) {
                $auth->removeChild($role, $permission);
            }
            $auth->remove($permission);
        }

        return true;
    }

    /**
     * @return array{0: string, 1: string}
     */
    private function names(): array
    {
        $permission = 'aigateway/manage';
        $role = 'admin';

        if (Yii::$app->hasModule('aigateway')) {
            $module = Yii::$app->getModule('aigateway');
            if ($module instanceof Module) {
                $permission = $module->permission;
                $role = $module->adminRole;
            }
        }

        return [$permission, $role];
    }
}
