<?php

declare(strict_types=1);

namespace Zloizaya\Yii2AiGateway\components;

use Zloizaya\Yii2AiGateway\components\provider\AiGatewayProviderInterface;
use Zloizaya\Yii2AiGateway\components\provider\OpenAiCompatibleProvider;
use Yii;
use yii\helpers\Json;
use yii\httpclient\Client;

/**
 * Низкоуровневый HTTP-клиент OpenAI-совместимого шлюза.
 *
 * Адреса, ключ и заголовки берутся только из провайдера. Транспорт можно
 * подменить callable-функцией (для тестов без сети) или переопределить
 * protected send().
 */
class AiGatewayClient
{
    private AiGatewayProviderInterface $provider;

    /** @var array<string, mixed> */
    private array $options;

    /** @var callable|null */
    private $transport;

    private string $providerName;

    /**
     * @param array<string, mixed> $options timeout, retries, retry_delay_ms,
     *        ssl_verify, log_enabled, default_max_tokens, default_model, provider_name
     * @param callable|null $transport function(string $method, string $url, array $headers, ?string $body): array
     */
    public function __construct(
        AiGatewayProviderInterface $provider,
        array $options = [],
        ?callable $transport = null
    ) {
        $this->provider = $provider;
        $this->options = $options;
        $this->transport = $transport;
        $this->providerName = (string)($options['provider_name'] ?? '');
    }

    /**
     * Запрос чата. Обязательный max_tokens подставляется из настроек.
     *
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     * @throws AiGatewayException
     */
    public function chat(array $payload): array
    {
        if (!isset($payload['max_tokens']) || (int)$payload['max_tokens'] <= 0) {
            $payload['max_tokens'] = max(1, (int)($this->options['default_max_tokens'] ?? 1024));
        }

        $model = (string)($payload['model'] ?? '');
        $startedAt = microtime(true);

        try {
            $response = $this->request('POST', $this->provider->getChatEndpoint(), $payload);
            $durationMs = $this->durationMs($startedAt);
            $usage = is_array($response['usage'] ?? null) ? $response['usage'] : [];
            $finishReason = (string)($response['choices'][0]['finish_reason'] ?? '');

            $this->log('info', 'chat.success', [
                'model' => $model,
                'status' => 'success',
                'duration_ms' => $durationMs,
                'prompt_tokens' => (int)($usage['prompt_tokens'] ?? 0),
                'completion_tokens' => (int)($usage['completion_tokens'] ?? 0),
                'total_tokens' => (int)($usage['total_tokens'] ?? 0),
                'finish_reason' => $finishReason,
            ]);

            if ($finishReason === 'length' || $finishReason === 'max_tokens') {
                $this->log('warning', 'chat.truncated', [
                    'model' => $model,
                    'status' => 'truncated',
                    'duration_ms' => $durationMs,
                    'finish_reason' => $finishReason,
                ]);
            }

            return $response;
        } catch (AiGatewayException $e) {
            $this->log('warning', 'chat.error', [
                'model' => $model,
                'status' => 'error',
                'duration_ms' => $this->durationMs($startedAt),
                'error_code' => $e->getErrorCode(),
                'http_status' => $e->getHttpStatus(),
            ]);
            throw $e;
        }
    }

    /**
     * GET /models: возвращает декодированный ответ API.
     *
     * @return array<string, mixed>
     * @throws AiGatewayException
     */
    public function models(): array
    {
        return $this->request('GET', $this->provider->getModelsEndpoint(), null);
    }

    /**
     * POST /embeddings: возвращает декодированный ответ API.
     *
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     * @throws AiGatewayException
     */
    public function embeddings(array $payload): array
    {
        if (!$this->provider->supportsEmbeddings()) {
            throw new AiGatewayException(
                AiGatewayException::CODE_EMBEDDINGS_NOT_SUPPORTED,
                'Провайдер «' . ($this->providerName !== '' ? $this->providerName : 'без имени') . '» не поддерживает эмбеддинги.',
                0,
                [],
                $this->providerName !== '' ? $this->providerName : null
            );
        }

        return $this->request('POST', $this->provider->getEmbeddingsEndpoint(), $payload);
    }

    /**
     * Проверка баланса/доступности провайдера.
     *
     * Если у провайдера задан getBalanceEndpoint(), выполняется отдельный GET-запрос
     * к этому адресу и разбирается поле balance/amount. Иначе выполняется пробный
     * чат с max_tokens=1: успешный ответ означает доступность, ошибка
     * insufficient_funds возвращается как BalanceResult с кодом insufficient_funds.
     * Ошибки API не выбрасываются наружу — они попадают в BalanceResult.
     */
    public function checkBalance(): BalanceResult
    {
        $providerName = $this->providerName;
        $endpoint = $this->provider->getBalanceEndpoint();

        if ($endpoint !== null && trim($endpoint) !== '') {
            try {
                $data = $this->request('GET', $endpoint, null);
                $balance = $this->findNumericField($data, ['balance', 'amount', 'available', 'credit', 'remaining', 'total_balance']);
                $currency = $this->findStringField($data, ['currency', 'currency_code']);
                $message = $balance !== null
                    ? 'Баланс получен.'
                    : 'Ответ шлюза получен, поле баланса не распознано.';

                return BalanceResult::success(
                    $providerName,
                    'endpoint',
                    $balance,
                    $currency,
                    $message,
                    ['endpoint' => $endpoint]
                );
            } catch (AiGatewayException $e) {
                return BalanceResult::failure(
                    $providerName,
                    'endpoint',
                    $e->getErrorCode(),
                    $e->getMessage(),
                    $e->getHttpStatus(),
                    $e->getDetails()
                );
            }
        }

        $model = $this->defaultModel();
        if ($model === '') {
            return BalanceResult::failure(
                $providerName,
                'chat_probe',
                AiGatewayException::CODE_BALANCE_UNAVAILABLE,
                'Не задана модель для пробного запроса баланса.',
                0
            );
        }

        try {
            $this->chat([
                'model' => $model,
                'messages' => [['role' => 'user', 'content' => 'ping']],
                'max_tokens' => 1,
            ]);

            return BalanceResult::success(
                $providerName,
                'chat_probe',
                null,
                null,
                'Провайдер доступен: пробный запрос выполнен.',
                ['model' => $model]
            );
        } catch (AiGatewayException $e) {
            return BalanceResult::failure(
                $providerName,
                'chat_probe',
                $e->getErrorCode(),
                $e->getMessage(),
                $e->getHttpStatus(),
                $e->getDetails()
            );
        }
    }

    /**
     * Выполняет HTTP-запрос с ретраями при 5xx и сетевых ошибках.
     *
     * @param array<string, mixed>|null $payload
     * @return array<string, mixed>
     * @throws AiGatewayException
     */
    protected function request(string $method, string $url, ?array $payload): array
    {
        $this->assertConfigured($url);

        $body = $payload === null ? null : Json::encode($payload);
        $headers = $this->provider->buildHeaders();
        $attempts = max(0, (int)($this->options['retries'] ?? 1)) + 1;
        $lastException = null;

        for ($attempt = 1; $attempt <= $attempts; $attempt++) {
            try {
                $result = $this->send($method, $url, $headers, $body);
            } catch (\Throwable $e) {
                $lastException = new AiGatewayException(
                    AiGatewayException::CODE_NETWORK_ERROR,
                    'Не удалось связаться с провайдером: ' . $this->safeTransportError($e->getMessage()),
                    0,
                    ['transport_error' => $this->safeTransportError($e->getMessage())],
                    $this->providerName !== '' ? $this->providerName : null,
                    $e
                );
                if ($attempt < $attempts) {
                    $this->sleepBeforeRetry();
                    continue;
                }

                throw $lastException;
            }

            $status = (int)$result['status'];
            $raw = (string)$result['body'];
            $json = $result['json'] ?? null;
            if (!is_array($json)) {
                $json = $this->decodeJson($raw);
            }

            if ($status >= 500 && $attempt < $attempts) {
                $this->log('warning', 'http.retry', [
                    'status' => 'retry',
                    'http_status' => $status,
                    'attempt' => $attempt,
                ]);
                $this->sleepBeforeRetry();
                continue;
            }

            $errorResponse = [
                'status_code' => $status,
                'json' => $json,
                'raw' => $raw,
            ];

            if ($status < 200 || $status >= 300) {
                throw $this->provider->normalizeError($errorResponse);
            }

            if (
                is_array($json)
                && isset($json['error'])
                && !isset($json['choices'])
                && !isset($json['data'])
            ) {
                throw $this->provider->normalizeError($errorResponse);
            }

            if ($json === null) {
                if (trim($raw) === '') {
                    return [];
                }

                throw new AiGatewayException(
                    AiGatewayException::CODE_INVALID_RESPONSE,
                    'Провайдер вернул некорректный JSON.',
                    $status,
                    [],
                    $this->providerName !== '' ? $this->providerName : null
                );
            }

            return $json;
        }

        if ($lastException !== null) {
            throw $lastException;
        }

        throw new AiGatewayException(
            AiGatewayException::CODE_UNKNOWN,
            'Запрос к провайдеру не выполнен.',
            0,
            [],
            $this->providerName !== '' ? $this->providerName : null
        );
    }

    /**
     * Точка подмены транспорта: yii2-httpclient или внедрённый callable.
     *
     * @param array<string, string> $headers
     * @return array{status: int, body: string, json?: array<string, mixed>|null}
     */
    protected function send(string $method, string $url, array $headers, ?string $body = null): array
    {
        if ($this->transport !== null) {
            $result = call_user_func($this->transport, $method, $url, $headers, $body);
            if (!is_array($result)) {
                throw new \RuntimeException('Транспорт вернул некорректный ответ.');
            }

            $raw = (string)($result['body'] ?? $result['content'] ?? '');
            $json = $result['json'] ?? null;

            return [
                'status' => (int)($result['status'] ?? $result['status_code'] ?? 0),
                'body' => $raw,
                'json' => is_array($json) ? $json : null,
            ];
        }

        $sslVerify = (bool)($this->options['ssl_verify'] ?? true);
        $options = [
            'timeout' => max(1, (int)($this->options['timeout'] ?? 30)),
            'sslVerifyPeer' => $sslVerify,
            'sslVerifyPeerName' => $sslVerify,
        ];

        $request = (new Client())
            ->createRequest()
            ->setMethod($method)
            ->setUrl($url)
            ->setHeaders($headers)
            ->setOptions($options);
        if ($body !== null) {
            $request->setContent($body);
        }

        $response = $request->send();
        $status = (int)$response->getStatusCode();
        $raw = (string)$response->getContent();
        $json = null;
        if ($raw !== '') {
            try {
                $decoded = Json::decode($raw, true);
                $json = is_array($decoded) ? $decoded : null;
            } catch (\Throwable) {
                $json = null;
            }
        }

        return ['status' => $status, 'body' => $raw, 'json' => $json];
    }

    private function assertConfigured(string $url): void
    {
        $name = $this->providerName !== '' ? $this->providerName : 'без имени';
        if ($this->provider->getBaseUrl() === '' || $url === '') {
            throw new AiGatewayException(
                AiGatewayException::CODE_NOT_CONFIGURED,
                'Провайдер «' . $name . '» не настроен: не задан base_url.',
                0,
                [],
                $this->providerName !== '' ? $this->providerName : null
            );
        }
        if ($this->provider->getApiKey() === '') {
            throw new AiGatewayException(
                AiGatewayException::CODE_NOT_CONFIGURED,
                'Провайдер «' . $name . '» не настроен: не задан API-ключ.',
                0,
                [],
                $this->providerName !== '' ? $this->providerName : null
            );
        }
    }

    private function defaultModel(): string
    {
        $model = trim((string)($this->options['default_model'] ?? ''));
        if ($model === '') {
            $model = trim((string)($this->options['model'] ?? ''));
        }
        if ($model !== '') {
            return $model;
        }

        if ($this->provider instanceof OpenAiCompatibleProvider) {
            $config = $this->provider->getConfig();

            return trim((string)($config['default_model'] ?? $config['model'] ?? ''));
        }

        return '';
    }

    /**
     * @return array<string, mixed>|null
     */
    private function decodeJson(string $raw): ?array
    {
        if (trim($raw) === '') {
            return null;
        }
        try {
            $decoded = Json::decode($raw, true);
        } catch (\Throwable) {
            return null;
        }

        return is_array($decoded) ? $decoded : null;
    }

    /**
     * @param array<string, mixed> $data
     * @param array<int, string> $keys
     */
    private function findNumericField(array $data, array $keys, int $depth = 0): ?float
    {
        foreach ($keys as $key) {
            if (array_key_exists($key, $data) && is_numeric($data[$key])) {
                return (float)$data[$key];
            }
        }
        if ($depth >= 2) {
            return null;
        }
        foreach ($data as $value) {
            if (is_array($value)) {
                $found = $this->findNumericField($value, $keys, $depth + 1);
                if ($found !== null) {
                    return $found;
                }
            }
        }

        return null;
    }

    /**
     * @param array<string, mixed> $data
     * @param array<int, string> $keys
     */
    private function findStringField(array $data, array $keys, int $depth = 0): ?string
    {
        foreach ($keys as $key) {
            if (isset($data[$key]) && is_scalar($data[$key]) && trim((string)$data[$key]) !== '') {
                return trim((string)$data[$key]);
            }
        }
        if ($depth >= 2) {
            return null;
        }
        foreach ($data as $value) {
            if (is_array($value)) {
                $found = $this->findStringField($value, $keys, $depth + 1);
                if ($found !== null) {
                    return $found;
                }
            }
        }

        return null;
    }

    private function durationMs(float $startedAt): int
    {
        return (int)round((microtime(true) - $startedAt) * 1000);
    }

    private function sleepBeforeRetry(): void
    {
        $delayMs = max(0, (int)($this->options['retry_delay_ms'] ?? 500));
        if ($delayMs > 0) {
            usleep($delayMs * 1000);
        }
    }

    /**
     * Пишет только метаданные (без ключа и текста промптов) в категорию aigateway.
     *
     * @param array<string, mixed> $meta
     */
    private function log(string $level, string $event, array $meta): void
    {
        if (!($this->options['log_enabled'] ?? true)) {
            return;
        }

        $payload = array_merge([
            'event' => $event,
            'provider' => $this->providerName,
        ], $meta);

        $message = Json::encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        match ($level) {
            'error' => Yii::error($message, 'aigateway'),
            'warning' => Yii::warning($message, 'aigateway'),
            default => Yii::info($message, 'aigateway'),
        };
    }

    private function safeTransportError(string $message): string
    {
        $message = trim($message);
        if ($message === '') {
            return 'нет ответа';
        }
        $apiKey = $this->provider->getApiKey();
        if ($apiKey !== '') {
            $message = str_replace($apiKey, '[скрыто]', $message);
        }
        $message = preg_replace('/Bearer\s+[A-Za-z0-9._\-]+/i', 'Bearer [скрыто]', $message) ?? $message;

        return mb_substr($message, 0, 300, 'UTF-8');
    }
}
