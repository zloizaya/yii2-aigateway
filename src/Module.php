<?php

declare(strict_types=1);

namespace Zloizaya\Yii2AiGateway;

use yii\base\Module as BaseModule;

/**
 * Модуль провайдеро-независимой интеграции с ИИ-шлюзами через
 * OpenAI-совместимый API.
 *
 * Подключается в секции `modules` конфигурации приложения. Layout админки
 * наследуется от приложения; при необходимости его можно переопределить
 * параметром `layout` конфигурации модуля.
 */
class Module extends BaseModule
{
    public const VERSION = '1.0.0';

    /** {@inheritdoc} */
    public $controllerNamespace = 'Zloizaya\Yii2AiGateway\controllers';

    /**
     * {@inheritdoc}
     *
     * @var string
     */
    public $defaultController = 'admin';

    /**
     * Право RBAC, необходимое для доступа к админке модуля.
     */
    public string $permission = 'aigateway/manage';

    /**
     * Роль, которой миграция права назначает разрешение (если роль есть).
     */
    public string $adminRole = 'admin';

    /**
     * Идентификатор компонента шлюза в приложении.
     */
    public string $gatewayComponent = 'aigateway';

    public function init(): void
    {
        parent::init();
        $this->setBasePath(dirname(__DIR__));
    }
}
