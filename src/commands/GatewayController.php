<?php

declare(strict_types=1);

namespace Zloizaya\Yii2AiGateway\commands;

use Zloizaya\Yii2AiGateway\components\AiGateway;
use Zloizaya\Yii2AiGateway\components\AiGatewayException;
use Zloizaya\Yii2AiGateway\models\RequestLog;
use Zloizaya\Yii2AiGateway\models\Setting;
use Yii;
use yii\base\InvalidConfigException;
use yii\console\Controller;
use yii\console\ExitCode;

/**
 * Консольные команды ИИ-шлюза.
 */
final class GatewayController extends Controller
{
    /** Провайдер для --provider. */
    public ?string $provider = null;

    /** Модель для aigateway/test. */
    public ?string $model = null;

    /** Промпт для aigateway/test. */
    public ?string $prompt = null;

    /** Срок хранения журнала для aigateway/cleanup. */
    public ?int $days = null;

    /** Идентификатор компонента шлюза в приложении. */
    public string $componentId = 'aigateway';

    /** {@inheritdoc} */
    public function options($actionID): array
    {
        return match ($actionID) {
            'models-refresh' => ['provider'],
            'balance' => ['provider'],
            'cleanup' => ['days'],
            'test' => ['provider', 'model', 'prompt'],
            default => [],
        };
    }

    private function gateway(): AiGateway
    {
        if (!Yii::$app->has($this->componentId)) {
            throw new InvalidConfigException('Компонент ИИ-шлюза «' . $this->componentId . '» не зарегистрирован.');
        }
        $gateway = Yii::$app->get($this->componentId);
        if (!$gateway instanceof AiGateway) {
            throw new InvalidConfigException('Компонент «' . $this->componentId . '» должен быть экземпляром ' . AiGateway::class . '.');
        }

        return $gateway;
    }

    /**
     * Список всех провайдеров из конфигурации (без API-ключей).
     */
    public function actionProviders(): int
    {
        $infos = $this->gateway()->providers();
        if ($infos === []) {
            $this->stdout("Провайдеры не настроены.\n");

            return ExitCode::OK;
        }

        foreach ($infos as $name => $info) {
            $default = !empty($info['default']) ? ' [по умолчанию]' : '';
            $enabled = !empty($info['enabled']) ? 'включён' : 'отключён';
            $embeddings = !empty($info['supports_embeddings']) ? 'да' : 'нет';
            $this->stdout(sprintf(
                "%s%s — %s, %s, эмбеддинги: %s\n  URL: %s\n  ключ: %s (источник: %s)\n",
                (string)$name,
                $default,
                (string)($info['label'] ?? $name),
                $enabled,
                $embeddings,
                (string)($info['base_url'] ?? ''),
                (string)($info['api_key_mask'] ?? '—'),
                (string)($info['api_key_source'] ?? 'none')
            ));
        }

        return ExitCode::OK;
    }

    /**
     * Обновление каталога моделей провайдера: GET /models → {{%ai_model_cache}}.
     */
    public function actionModelsRefresh(): int
    {
        $provider = $this->provider !== null ? trim($this->provider) : '';
        $gateway = $this->gateway();
        try {
            $providerName = $provider !== '' ? $provider : $gateway->providerRegistry()->getDefaultName();
            $count = $gateway->refreshModels($provider !== '' ? $provider : null);
            $this->stdout("Каталог моделей провайдера «{$providerName}» обновлён: {$count}.\n");

            return ExitCode::OK;
        } catch (AiGatewayException $e) {
            $this->stderr('Ошибка обновления каталога [' . $e->getErrorCode() . ']: ' . $e->getMessage() . "\n");

            return ExitCode::UNSPECIFIED_ERROR;
        } catch (\Throwable $e) {
            $this->stderr('Ошибка обновления каталога: ' . $e->getMessage() . "\n");

            return ExitCode::UNSPECIFIED_ERROR;
        }
    }

    /**
     * Проверка баланса/доступности провайдера.
     */
    public function actionBalance(): int
    {
        $provider = $this->provider !== null ? trim($this->provider) : '';
        try {
            $service = $this->gateway()->balanceService();
            $service->clearCache($provider !== '' ? $provider : null);
            $result = $service->check($provider !== '' ? $provider : null);
        } catch (AiGatewayException $e) {
            $this->stderr('Ошибка проверки баланса [' . $e->getErrorCode() . ']: ' . $e->getMessage() . "\n");

            return ExitCode::UNSPECIFIED_ERROR;
        } catch (\Throwable $e) {
            $this->stderr('Ошибка проверки баланса: ' . $e->getMessage() . "\n");

            return ExitCode::UNSPECIFIED_ERROR;
        }

        $this->stdout('Провайдер: ' . $result->provider . "\n");
        $this->stdout('Способ: ' . $result->method . "\n");
        $this->stdout('Статус: ' . ($result->ok ? 'доступен' : 'недоступен') . "\n");
        if ($result->balance !== null) {
            $this->stdout('Баланс: ' . number_format($result->balance, 2, ',', ' ')
                . ($result->currency !== null ? ' ' . $result->currency : '') . "\n");
        }
        $this->stdout('Сообщение: ' . $result->message . "\n");
        if ($result->code !== null) {
            $this->stdout('Код: ' . $result->code . "\n");
        }

        return $result->ok ? ExitCode::OK : ExitCode::UNSPECIFIED_ERROR;
    }

    /**
     * Удаление старых записей журнала запросов.
     */
    public function actionCleanup(): int
    {
        $days = $this->days ?? Setting::getInt(Setting::KEY_LOG_RETENTION_DAYS, 90);
        $days = max(1, $days);

        try {
            $deleted = RequestLog::purgeOlderThan($days);
        } catch (\Throwable $e) {
            $this->stderr('Ошибка очистки журнала: ' . $e->getMessage() . "\n");

            return ExitCode::UNSPECIFIED_ERROR;
        }

        $this->stdout("Удалено записей журнала запросов: {$deleted} (старше {$days} дн.).\n");

        return ExitCode::OK;
    }

    /**
     * Тестовый запрос к чату выбранного провайдера/модели.
     */
    public function actionTest(): int
    {
        $provider = $this->provider !== null ? trim($this->provider) : '';
        $model = $this->model !== null ? trim($this->model) : '';
        $prompt = $this->prompt !== null ? trim($this->prompt) : '';
        if ($prompt === '') {
            $prompt = 'Привет! Коротко ответь, работает ли шлюз.';
        }

        try {
            $response = $this->gateway()->chat(
                $model !== '' ? $model : null,
                $prompt,
                null,
                [],
                $provider !== '' ? $provider : null
            );
        } catch (AiGatewayException $e) {
            $this->stderr(
                'Ошибка запроса [' . $e->getErrorCode()
                . ($e->getHttpStatus() > 0 ? ', HTTP ' . $e->getHttpStatus() : '')
                . ']: ' . $e->getMessage() . "\n"
            );

            return ExitCode::UNSPECIFIED_ERROR;
        } catch (\Throwable $e) {
            $this->stderr('Ошибка запроса: ' . $e->getMessage() . "\n");

            return ExitCode::UNSPECIFIED_ERROR;
        }

        $this->stdout('Провайдер: ' . ($response->provider ?? '—') . "\n");
        $this->stdout('Модель: ' . ($response->model ?? '—') . "\n");
        $this->stdout('Токены: ' . $response->getTotalTokens() . "\n");
        $this->stdout('Стоимость: ' . number_format($response->cost, 4, ',', ' ') . " ₽\n");
        $this->stdout('Длительность: ' . $response->durationMs . " мс\n");
        if ($response->truncated) {
            $this->stdout("Внимание: ответ обрезан по лимиту токенов.\n");
        }
        $this->stdout("Ответ:\n" . $response->content . "\n");

        return ExitCode::OK;
    }
}
