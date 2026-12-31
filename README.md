# Yii2 AI Gateway

Провайдеро-независимый шлюз к ИИ-сервисам с OpenAI-совместимым API для Yii2: чат, эмбеддинги, каталог моделей, проверка баланса, расчёт стоимости, журнал запросов, системные промпты и админка.

A provider-agnostic AI gateway module for Yii2. It talks to any OpenAI-compatible API (OpenAI, local gateways, compatible cloud providers), with configurable providers, chat/embeddings, model catalog, balance checks, cost calculation, request logging, system prompts and a Bootstrap 5 admin UI.

## Возможности

- Провайдеры описываются конфигурацией: `base_url`, пути API, заголовки, включение/отключение, эмбеддинги.
- API-ключи не хранятся в БД и не попадают в журнал/админку: только переменные окружения, файл конфигурации или `params['aigateway']`.
- Чат с историей сообщений, системными промптами (строкой, ID или записью из БД), лимитом токенов и температурой.
- Эмбеддинги для одиночного текста или списка текстов.
- Каталог моделей провайдера с кэшированием в БД и расчётом стоимости запросов по ценам каталога.
- Проверка баланса/доступности провайдера (отдельный endpoint или пробный чат) с коротким кэшем.
- Журнал запросов с фильтрами и сводкой, очистка по сроку хранения.
- Админка на Bootstrap 5 и консольные команды.
- Типизированные ошибки `AiGatewayException` с машинными кодами.
- Тесты PHPUnit и статический анализ PHPStan.

## Требования

- PHP >= 8.1, расширение `ext-mbstring`.
- `yiisoft/yii2` ^2.0.54, `yiisoft/yii2-httpclient` ^2.0, `yiisoft/yii2-bootstrap5` ^2.0.
- Yii2-приложение (web + console). Для полноценной работы админки, журнала, настроек и кэша каталога нужна БД и применённые миграции.
- Доступ к провайдеру с OpenAI-совместимым API.

## Установка

```bash
composer require zloizaya/yii2-aigateway
```

### Миграции

Пакет содержит миграции, которые создают таблицы с префиксом приложения (`{{%ai_*}}`) и разрешение RBAC:

```bash
php yii migrate --migrationPath=@vendor/zloizaya/yii2-aigateway/migrations
```

Создаются таблицы:

- `{{%ai_system_prompt}}` — системные промпты;
- `{{%ai_request_log}}` — журнал запросов;
- `{{%ai_model_cache}}` — кэш каталога моделей и цен;
- `{{%ai_setting}}` — настройки шлюза;
- `{{%ai_provider_config}}` — несекретные overrides провайдеров.

Вторая миграция создаёт разрешение `aigateway/manage` и назначает его роли `admin`, если `authManager` настроен и роль уже существует. Если `authManager` в консольном приложении не настроен, миграция пропускается. Имена разрешения и роли можно изменить через настройки модуля `aigateway` (см. ниже) — миграция читает их из зарегистрированного модуля.

## Конфигурация

### Web-приложение

Добавьте компонент шлюза, модуль админки и, при необходимости, копию примера конфигурации провайдеров:

```php
// config/web.php
return [
    'components' => [
        'aigateway' => [
            'class' => \Zloizaya\Yii2AiGateway\components\AiGateway::class,
            'configPath' => '@app/config/aigateway.php',
        ],
    ],
    'modules' => [
        'aigateway' => [
            'class' => \Zloizaya\Yii2AiGateway\Module::class,
            // Необязательно: layout админки вашего приложения.
            // Если не задан, используется layout приложения по умолчанию.
            'layout' => '@app/views/layouts/admin',
            // Необязательные настройки:
            'permission' => 'aigateway/manage',
            'adminRole' => 'admin',
            'gatewayComponent' => 'aigateway',
        ],
    ],
];
```

Скопируйте пример конфигурации провайдеров:

```bash
cp vendor/zloizaya/yii2-aigateway/config/aigateway.php.dist config/aigateway.php
```

Пример `config/aigateway.php`:

```php
<?php

use Zloizaya\Yii2AiGateway\components\provider\OpenAiCompatibleProvider;

return [
    'default_provider' => 'openai',
    'default_model' => '',
    'default_max_tokens' => 4096,
    'default_temperature' => 0.7,
    'catalog_ttl' => 86400,
    'log_retention_days' => 90,
    'balance_cache_ttl' => 60,

    'http' => [
        'timeout' => 180,
        'retries' => 1,
        'retry_delay_ms' => 500,
        'ssl_verify' => true,
        'log_enabled' => true,
    ],

    'providers' => [
        'openai' => [
            'class' => OpenAiCompatibleProvider::class,
            'label' => 'OpenAI',
            'base_url' => 'https://api.openai.com/v1',
            'api_key' => '',
            'enabled' => true,
            'supports_embeddings' => true,
            'chat_path' => '/chat/completions',
            'models_path' => '/models',
            'embeddings_path' => '/embeddings',
            'balance_endpoint' => null,
            'extra_headers' => [],
        ],
    ],
];
```

Пути `chat_path`, `models_path`, `embeddings_path` и `balance_endpoint`/`balance_path` могут быть относительными (добавляются к `base_url`) или абсолютными URL. Для провайдера можно задать `default_model`, `extra_headers` и другие параметры.

Также поддерживаются:

- `config` компонента `aigateway` — inline-массив, накладываемый поверх файла;
- `params['aigateway']` — секция параметров приложения, перекрывающая конфигурацию;
- административные настройки в БД (`{{%ai_setting}}`) и non-secret overrides провайдеров (`{{%ai_provider_config}}`) — перекрывают значения по умолчанию после сохранения в админке.

Порядок приоритета конфигурации: встроенные значения → файл `configPath` → inline `config` → `params['aigateway']` → сохранённые настройки/overrides в БД. API-ключи и переменные окружения имеют отдельный приоритет (см. ниже).

### Переменные окружения

API-ключи рекомендуется передавать только через окружение:

- `AIGATEWAY_<PROVIDER>_API_KEY` — ключ конкретного провайдера. Имя провайдера переводится в верхний регистр, неалфанумерические символы заменяются на `_`: `openai` → `AIGATEWAY_OPENAI_API_KEY`, `my-gateway` → `AIGATEWAY_MY_GATEWAY_API_KEY`.
- `AIGATEWAY_API_KEY` — общий ключ для всех провайдеров, у которых нет отдельного ключа.
- `AIGATEWAY_PROVIDER` — имя провайдера по умолчанию.
- `AIGATEWAY_BASE_URL` — переопределяет `base_url` провайдера по умолчанию.

Приоритет ключа для провайдера: `AIGATEWAY_<PROVIDER>_API_KEY` → `AIGATEWAY_API_KEY` → `api_key` из файла конфигурации → `api_key` из `params['aigateway']`.

### Консольное приложение

Чтобы использовать консольные команды, добавьте компонент и модуль в консольную конфигурацию (или общий `config/common.php`) и зарегистрируйте контроллер команд:

```php
// config/console.php
return [
    'components' => [
        'aigateway' => [
            'class' => \Zloizaya\Yii2AiGateway\components\AiGateway::class,
            'configPath' => '@app/config/aigateway.php',
        ],
    ],
    'modules' => [
        'aigateway' => [
            'class' => \Zloizaya\Yii2AiGateway\Module::class,
            // Для миграции RBAC в консоли должен быть authManager.
            // 'permission' => 'aigateway/manage',
            // 'adminRole' => 'admin',
        ],
    ],
    'controllerMap' => [
        'aigateway' => \Zloizaya\Yii2AiGateway\commands\GatewayController::class,
    ],
];
```

Если компонент шлюза зарегистрирован под другим ID, укажите его в свойстве `componentId` контроллера:

```php
'controllerMap' => [
    'aigateway' => [
        'class' => \Zloizaya\Yii2AiGateway\commands\GatewayController::class,
        'componentId' => 'ai',
    ],
],
```

Для админки в этом случае задайте `'gatewayComponent' => 'ai'` в настройках модуля.

### Маршруты, меню и layout

Пакет не содержит `Bootstrap` и не навязывает пункт меню. Админка доступна по стандартным маршрутам модуля: `/aigateway` (редирект на промпты), `/aigateway/admin/prompts`, `/aigateway/admin/logs`, `/aigateway/admin/models`, `/aigateway/admin/settings` и т. д.

Пример красивых URL (адаптируйте под свой `urlManager`):

```php
'urlManager' => [
    'enablePrettyUrl' => true,
    'showScriptName' => false,
    'rules' => [
        'admin/aigateway' => 'aigateway/admin/index',
        'admin/aigateway/prompts' => 'aigateway/admin/prompts',
        'admin/aigateway/prompt-create' => 'aigateway/admin/prompt-create',
        'admin/aigateway/prompt-update/<id:\d+>' => 'aigateway/admin/prompt-update',
        'admin/aigateway/prompt-delete/<id:\d+>' => 'aigateway/admin/prompt-delete',
        'admin/aigateway/prompt-toggle/<id:\d+>' => 'aigateway/admin/prompt-toggle',
        'admin/aigateway/prompt-set-default/<id:\d+>' => 'aigateway/admin/prompt-set-default',
        'admin/aigateway/logs' => 'aigateway/admin/logs',
        'admin/aigateway/models' => 'aigateway/admin/models',
        'admin/aigateway/models-refresh' => 'aigateway/admin/models-refresh',
        'admin/aigateway/settings' => 'aigateway/admin/settings',
    ],
],
```

Пример пункта меню для вашей админки:

```php
[
    'label' => 'ИИ-шлюз',
    'url' => ['/aigateway/admin/prompts'],
    'visible' => !Yii::$app->user->isGuest && Yii::$app->user->can('aigateway/manage'),
],
```

Страницы админки рендерятся без собственного layout и используют разметку Bootstrap 5. Укажите `layout` модуля или полагайтесь на layout приложения; layout должен подключать Bootstrap 5 (или его CSS) и выводить flash-сообщения сессии (`success`/`error`).

### Доступ (RBAC)

Доступ к `AdminController` закрыт `AccessControl` с разрешением из настройки `permission` модуля (по умолчанию `aigateway/manage`). Миграция `m261231_170100_add_aigateway_permission` создаёт это разрешение и назначает его роли `adminRole` (по умолчанию `admin`), если роль существует. Для другого имени разрешения/роли измените настройки модуля `aigateway` в консольной конфигурации и выполните миграцию (или назначьте разрешение вручную через `authManager`).

## Использование

Получите компонент шлюза:

```php
use Zloizaya\Yii2AiGateway\components\AiGateway;
use Zloizaya\Yii2AiGateway\components\AiGatewayException;

$gateway = Yii::$app->get('aigateway');
```

### Чат

```php
try {
    $response = $gateway->chat(
        model: 'gpt-4o-mini',
        prompt: 'Кратко объясни, что такое HTTP-кэш.',
        options: [
            'system_prompt' => 'Ты помогаешь разработчикам.',
            'temperature' => 0.2,
            'max_tokens' => 512,
            // Можно передать SystemPrompt, его ID или system_prompt_id.
        ],
        provider: 'openai',
    );

    echo $response->content;
    echo $response->cost;                         // стоимость по каталогу моделей
    var_dump($response->truncated);               // true, если ответ обрезан по лимиту
    var_dump($response->usage);                   // prompt/completion/total tokens
} catch (AiGatewayException $e) {
    // $e->getErrorCode(), $e->getHttpStatus(), $e->getDetails(), $e->getProvider()
    Yii::error($e->getErrorCode() . ': ' . $e->getMessage(), 'aigateway');
}
```

История сообщений и системный промпт:

```php
$response = $gateway->chat(
    messages: [
        ['role' => 'user', 'content' => 'Привет!'],
        ['role' => 'assistant', 'content' => 'Здравствуйте!'],
        ['role' => 'user', 'content' => 'Что умеешь?'],
    ],
    options: [
        'system_prompt_id' => 1, // или system_prompt => 'Текст инструкции'
        'max_tokens' => 1024,
    ],
);
```

Если системный промпт не передан явно и в запросе не указан `system_prompt_id`, используется активный системный промпт по умолчанию из `{{%ai_system_prompt}}` (если он есть). Если модель не указана в запросе, берётся модель из настроек, затем `default_model` провайдера.

Ответ чата — объект `ChatResponse` с полями `content`, `usage`, `finishReason`, `model`, `provider`, `cost`, `truncated`, `durationMs`, `raw`. Каждый запрос (успешный и с ошибкой) пишется в `{{%ai_request_log}}` без текстов промптов и API-ключей.

### Эмбеддинги

```php
$vectors = $gateway->embeddings(
    model: 'text-embedding-3-small',
    input: 'Текст для векторизации',
    provider: 'openai',
);

// Или список текстов:
$vectors = $gateway->embeddings('text-embedding-3-small', ['Первый текст', 'Второй текст']);
```

Возвращается декодированный JSON-ответ провайдера. Если провайдер отключил эмбеддинги (`supports_embeddings => false`) или они не поддерживаются, выбрасывается `AiGatewayException` с кодом `embeddings_not_supported`.

### Каталог моделей

```php
$models = $gateway->models('openai');          // ModelCache[] из кэша с учётом catalog_ttl
$refreshedCount = $gateway->refreshModels('openai'); // принудительное обновление из GET /models
```

Обновление запрашивает список моделей у провайдера и сохраняет его в `{{%ai_model_cache}}` вместе с ценами (если провайдер их отдаёт). Настройка `catalog_ttl` и кнопка обновления в админке/CLI управляют актуальностью кэша.

### Баланс и доступность

```php
$result = $gateway->balance('openai');

if ($result->ok) {
    echo $result->balance ?? 'н/д';
    echo $result->currency ?? '';
    echo $result->message;
} else {
    echo $result->code . ': ' . $result->message;
}

// Сбросить кэш баланса провайдера:
$gateway->balanceService()->clearCache('openai');
```

Если у провайдера задан `balance_endpoint` (или `balance_path`), выполняется GET-запрос и из ответа извлекаются `balance`/`amount`/... и `currency`. Иначе выполняется пробный чат с `max_tokens=1`: успешный ответ означает доступность, а ошибка (например, `insufficient_funds`) возвращается в `BalanceResult` без исключения. Результаты кэшируются в `Yii::$app->cache` на `balance_cache_ttl` секунд (включая неуспешные).

### Стоимость запроса

```php
$cost = $gateway->cost($response->usage, 'gpt-4o-mini', 'openai');
```

Стоимость считается по `usage` и ценам из кэша каталога моделей: `(prompt_tokens / 1e6) * price_in + (completion_tokens / 1e6) * price_out`. Если цен нет, возвращается `0.0`. В журнале стоимость сохраняется в `cost_rub`.

### Провайдеры

```php
$providers = $gateway->providers();
// [ 'openai' => ['name', 'label', 'class', 'base_url', 'enabled',
//                'supports_embeddings', 'api_key_source', 'api_key_mask', ...], ... ]
```

Описание безопасно для вывода в интерфейсе: ключ маскируется, полный API-ключ не возвращается.

### Системные промпты

Модель `Zloizaya\Yii2AiGateway\models\SystemPrompt` — обычный ActiveRecord. Промпты можно создавать, редактировать, включать/выключать и назначать по умолчанию через админку либо программно:

```php
$prompt = new \Zloizaya\Yii2AiGateway\models\SystemPrompt();
$prompt->name = 'Ассистент разработчика';
$prompt->content = 'Отвечай кратко и по делу.';
$prompt->is_active = 1;
$prompt->is_default = 1;
$prompt->save();
```

## Консольные команды

```bash
php yii aigateway/providers
php yii aigateway/models-refresh [--provider=openai]
php yii aigateway/balance [--provider=openai]
php yii aigateway/cleanup [--days=90]
php yii aigateway/test [--provider=openai] [--model=gpt-4o-mini] [--prompt="Привет"]
```

- `providers` — список провайдеров, URL, статус, маска и источник ключа;
- `models-refresh` — обновить каталог моделей (по умолчанию для провайдера по умолчанию);
- `balance` — сбросить кэш и проверить баланс/доступность (ненулевой код возврата при недоступности);
- `cleanup` — удалить записи журнала старше указанного числа дней (по умолчанию `log_retention_days`);
- `test` — отправить тестовый запрос чата и вывести ответ, токены, стоимость и длительность.

## Админка

Маршрут по умолчанию: `/aigateway` → `/aigateway/admin/prompts` (с правилами URL из примера выше — `/admin/aigateway/...`).

Разделы:

- **Системные промпты** — CRUD, активность, промпт по умолчанию;
- **Журнал запросов** — фильтры по провайдеру/модели/статусу/датам, сводные карточки токенов и стоимости, пагинация;
- **Каталог моделей** — просмотр кэша по провайдеру, обновление из API;
- **Настройки** — провайдер и модель по умолчанию, лимит токенов, температура, TTL каталога, срок хранения журнала; несекретные overrides провайдеров (`base_url`, `enabled`, `supports_embeddings`, дополнительные заголовки). API-ключи здесь не редактируются — показываются только маска и источник.

## Свой провайдер

Провайдер — класс, реализующий `Zloizaya\Yii2AiGateway\components\provider\AiGatewayProviderInterface`. Его нужно указать в секции `providers` конфигурации:

```php
'providers' => [
    'my-provider' => [
        'class' => \app\components\MyAiProvider::class,
        'base_url' => 'https://ai.example.com/v1',
        'enabled' => true,
        'supports_embeddings' => false,
        // ... произвольные параметры, которые получит конструктор
    ],
],
```

Конструктор получает один аргумент — массив настроек провайдера (уже с разрешённым `api_key`, `base_url`, `extra_headers` и т. д.). Если класс не найден, не реализует интерфейс или не создаётся, выбрасывается `AiGatewayException` с кодом `provider_config_error`.

## Тесты и статический анализ

```bash
composer install
composer test
composer analyse
```

Тесты не требуют БД и сети: HTTP-транспорт, логирование и цены подменяются callable-функциями.

## Лицензия

BSD-3-Clause. См. [LICENSE.md](LICENSE.md).
