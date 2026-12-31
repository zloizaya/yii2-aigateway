<?php

declare(strict_types=1);

namespace Zloizaya\Yii2AiGateway\services;

use Zloizaya\Yii2AiGateway\components\AiGatewayClient;
use Zloizaya\Yii2AiGateway\components\AiGatewayException;
use Zloizaya\Yii2AiGateway\components\DatabaseReconnector;
use Zloizaya\Yii2AiGateway\components\ChatResponse;
use Zloizaya\Yii2AiGateway\components\provider\ProviderRegistry;
use Zloizaya\Yii2AiGateway\models\ModelCache;
use Zloizaya\Yii2AiGateway\models\RequestLog;
use Zloizaya\Yii2AiGateway\models\Setting;
use Zloizaya\Yii2AiGateway\models\SystemPrompt;
use Yii;
use yii\helpers\Json;

/**
 * Сервис чата: собирает сообщения, вызывает провайдера, считает стоимость
 * и пишет запись в {{%ai_request_log}}.
 */
class ChatService
{
    private ProviderRegistry $registry;

    /** @var array<string, mixed> */
    private array $options;

    /** @var callable|null */
    private $transport;

    /** @var callable(array<string, mixed>): void|null */
    private $requestLogger;

    /** @var callable(string, string): ?string|null */
    private $pricingResolver;

    /** @var callable(int): ?SystemPrompt|null */
    private $promptResolver;

    /**
     * @param array<string, mixed> $options
     */
    public function __construct(
        ProviderRegistry $registry,
        array $options = [],
        ?callable $transport = null,
        ?callable $requestLogger = null,
        ?callable $pricingResolver = null,
        ?callable $promptResolver = null
    ) {
        $this->registry = $registry;
        $this->options = $options;
        $this->transport = $transport;
        $this->requestLogger = $requestLogger;
        $this->pricingResolver = $pricingResolver;
        $this->promptResolver = $promptResolver;
    }

    /**
     * Отправляет сообщения в чат и возвращает ChatResponse.
     *
     * Параметры: provider, model, prompt, messages, system_prompt,
     * system_prompt_id, max_tokens, temperature, options и произвольные
     * поля payload OpenAI (top_p, stop, response_format и т. п.).
     *
     * @param array<string, mixed> $params
     * @throws AiGatewayException
     */
    public function chat(array $params): ChatResponse
    {
        $providerName = trim((string)($params['provider'] ?? ''));
        if ($providerName === '') {
            $providerName = $this->registry->getDefaultName();
        }

        $provider = $this->registry->get($providerName);

        $model = trim((string)($params['model'] ?? ''));
        if ($model === '') {
            $model = trim((string)($this->options['default_model'] ?? ''));
        }
        if ($model === '') {
            $model = trim(Setting::get('default_model', ''));
        }
        if ($model === '') {
            $model = (string)($this->registry->getProviderInfo($providerName)['default_model'] ?? '');
        }
        if ($model === '') {
            throw new AiGatewayException(
                AiGatewayException::CODE_INVALID_REQUEST,
                'Не задана модель для запроса чата.',
                0,
                [],
                $providerName
            );
        }

        $maxTokens = $params['max_tokens'] ?? $this->options['default_max_tokens'] ?? Setting::getInt('default_max_tokens', 1024);
        $maxTokens = max(1, (int)$maxTokens);
        $temperature = $params['temperature'] ?? $this->options['default_temperature'] ?? Setting::getFloat('default_temperature', 0.7);

        [$systemContent, $systemPromptId] = $this->resolveSystemPrompt($params);

        $messages = [];
        if (is_array($params['messages'] ?? null)) {
            foreach ($params['messages'] as $message) {
                if (!is_array($message)) {
                    continue;
                }
                $role = trim((string)($message['role'] ?? ''));
                $content = $message['content'] ?? '';
                if ($role === '' || !is_scalar($content)) {
                    continue;
                }
                $messages[] = ['role' => $role, 'content' => (string)$content];
            }
        }
        $prompt = isset($params['prompt']) && is_scalar($params['prompt']) ? trim((string)$params['prompt']) : '';
        if ($prompt !== '') {
            $messages[] = ['role' => 'user', 'content' => $prompt];
        }
        if ($messages === []) {
            throw new AiGatewayException(
                AiGatewayException::CODE_INVALID_REQUEST,
                'Не переданы сообщения для чата (messages или prompt).',
                0,
                [],
                $providerName
            );
        }
        if ($systemContent !== null && trim($systemContent) !== '') {
            array_unshift($messages, ['role' => 'system', 'content' => $systemContent]);
        }

        $reserved = [
            'provider',
            'model',
            'prompt',
            'messages',
            'system_prompt',
            'system_prompt_id',
            'max_tokens',
            'temperature',
            'options',
        ];
        $payload = [];
        if (is_array($params['options'] ?? null)) {
            $payload = $params['options'];
        }
        foreach ($params as $key => $value) {
            if (in_array($key, $reserved, true) || $value === null) {
                continue;
            }
            $payload[$key] = $value;
        }
        $payload['model'] = $model;
        $payload['messages'] = $messages;
        $payload['max_tokens'] = $maxTokens;
        if ($temperature !== '' && is_numeric($temperature)) {
            $payload['temperature'] = (float)$temperature;
        }

        $clientOptions = array_merge(
            $this->registry->getHttpOptions($providerName),
            $this->options,
            [
                'provider_name' => $providerName,
                'default_model' => $model,
                'default_max_tokens' => $maxTokens,
            ]
        );
        $client = new AiGatewayClient($provider, $clientOptions, $this->transport);

        $startedAt = microtime(true);
        try {
            $raw = $client->chat($payload);
            $durationMs = (int)round((microtime(true) - $startedAt) * 1000);
            DatabaseReconnector::ensure();
            $response = ChatResponse::fromArray($raw, $providerName, $model, $durationMs);
            $cost = (new CostCalculator())->calculateFromJson($response->usage, $this->resolvePricingJson($providerName, $model));
            $response = new ChatResponse(
                $response->content,
                $response->usage,
                $response->finishReason,
                $response->model,
                $response->provider,
                $cost,
                $response->truncated,
                $durationMs,
                $response->raw
            );

            if ($response->truncated) {
                Yii::warning(
                    Json::encode([
                        'event' => 'chat.truncated',
                        'provider' => $providerName,
                        'model' => $model,
                        'finish_reason' => $response->finishReason,
                    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                    'aigateway'
                );
            }

            $this->writeLog([
                'provider' => $providerName,
                'model' => $model,
                'system_prompt_id' => $systemPromptId,
                'prompt_tokens' => $response->getPromptTokens(),
                'completion_tokens' => $response->getCompletionTokens(),
                'total_tokens' => $response->getTotalTokens(),
                'cost_rub' => $cost,
                'finish_reason' => $response->finishReason,
                'status' => RequestLog::STATUS_SUCCESS,
                'error_code' => null,
                'duration_ms' => $durationMs,
            ]);

            return $response;
        } catch (AiGatewayException $e) {
            $this->writeLog([
                'provider' => $providerName,
                'model' => $model,
                'system_prompt_id' => $systemPromptId,
                'prompt_tokens' => 0,
                'completion_tokens' => 0,
                'total_tokens' => 0,
                'cost_rub' => 0.0,
                'finish_reason' => null,
                'status' => RequestLog::STATUS_ERROR,
                'error_code' => $e->getErrorCode(),
                'duration_ms' => (int)round((microtime(true) - $startedAt) * 1000),
            ]);

            throw $e;
        }
    }

    /**
     * @param array<string, mixed> $params
     * @return array{0: string|null, 1: int|null}
     */
    private function resolveSystemPrompt(array $params): array
    {
        $raw = $params['system_prompt'] ?? null;
        $id = isset($params['system_prompt_id']) && is_numeric($params['system_prompt_id'])
            ? (int)$params['system_prompt_id']
            : null;

        if ($raw instanceof SystemPrompt) {
            return [trim((string)$raw->content), (int)$raw->id > 0 ? (int)$raw->id : $id];
        }
        if (is_int($raw) || (is_string($raw) && ctype_digit(trim($raw)) && $id === null)) {
            $id = (int)$raw;
        } elseif (is_string($raw) && trim($raw) !== '') {
            return [trim($raw), $id];
        }

        if ($id !== null && $id > 0) {
            $prompt = $this->loadPromptById($id);
            if ($prompt === null) {
                throw new AiGatewayException(
                    AiGatewayException::CODE_INVALID_REQUEST,
                    'Системный промпт #' . $id . ' не найден.',
                    0,
                    []
                );
            }

            return [trim((string)$prompt->content), (int)$prompt->id > 0 ? (int)$prompt->id : $id];
        }

        $default = $this->loadDefaultPrompt();
        if ($default !== null) {
            return [trim((string)$default->content), (int)$default->id > 0 ? (int)$default->id : null];
        }

        return [null, null];
    }

    private function loadPromptById(int $id): ?SystemPrompt
    {
        if ($this->promptResolver !== null) {
            return call_user_func($this->promptResolver, $id);
        }
        try {
            return SystemPrompt::findOne($id);
        } catch (\Throwable) {
            return null;
        }
    }

    private function loadDefaultPrompt(): ?SystemPrompt
    {
        if ($this->promptResolver !== null) {
            return call_user_func($this->promptResolver, 0);
        }
        try {
            return SystemPrompt::find()
                ->where(['is_active' => 1, 'is_default' => 1])
                ->orderBy(['id' => SORT_ASC])
                ->one();
        } catch (\Throwable) {
            return null;
        }
    }

    private function resolvePricingJson(string $provider, string $model): ?string
    {
        if ($this->pricingResolver !== null) {
            $value = call_user_func($this->pricingResolver, $provider, $model);

            return is_string($value) ? $value : null;
        }

        try {
            $row = ModelCache::find()
                ->select('pricing_json')
                ->where(['provider' => $provider, 'model_id' => $model])
                ->asArray()
                ->one();
        } catch (\Throwable) {
            return null;
        }
        $pricing = is_array($row) ? ($row['pricing_json'] ?? null) : null;

        return is_string($pricing) && trim($pricing) !== '' ? $pricing : null;
    }

    /**
     * @param array<string, mixed> $data
     */
    private function writeLog(array $data): void
    {
        $data['user_id'] = $this->currentUserId();
        $data['created_at'] = time();

        if ($this->requestLogger !== null) {
            call_user_func($this->requestLogger, $data);

            return;
        }

        DatabaseReconnector::ensure();

        try {
            $log = new RequestLog();
            $log->setAttributes($data, false);
            $log->save(false);
        } catch (\Throwable $e) {
            Yii::warning(
                Json::encode([
                    'event' => 'request_log.write_failed',
                    'error' => mb_substr($e->getMessage(), 0, 200, 'UTF-8'),
                ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                'aigateway'
            );
        }
    }

    private function currentUserId(): ?int
    {
        if (Yii::$app instanceof \yii\web\Application && Yii::$app->has('user')) {
            $user = Yii::$app->get('user');
            if (!$user->getIsGuest() && $user->getId() !== null) {
                return (int)$user->getId();
            }
        }

        return null;
    }
}
