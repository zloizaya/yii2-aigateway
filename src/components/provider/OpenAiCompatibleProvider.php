<?php

declare(strict_types=1);

namespace Zloizaya\Yii2AiGateway\components\provider;

use Zloizaya\Yii2AiGateway\components\AiGatewayException;
use yii\helpers\Json;

/**
 * Провайдер OpenAI-совместимого API.
 *
 * Стандартные пути: /chat/completions, /models, /embeddings.
 * Адрес, ключ, пути и дополнительные заголовки берутся из конфигурации.
 */
class OpenAiCompatibleProvider implements AiGatewayProviderInterface
{
    /** @var array<string, mixed> */
    private array $config;

    /**
     * @param array<string, mixed> $config Настройки провайдера из ProviderRegistry
     */
    public function __construct(array $config = [])
    {
        $this->config = $config;
    }

    public function getBaseUrl(): string
    {
        return rtrim(trim((string)($this->config['base_url'] ?? '')), '/');
    }

    public function getApiKey(): string
    {
        return trim((string)($this->config['api_key'] ?? ''));
    }

    /**
     * @return array<string, string>
     */
    public function buildHeaders(): array
    {
        $headers = [
            'Content-Type' => 'application/json',
            'Accept' => 'application/json',
        ];

        $apiKey = $this->getApiKey();
        if ($apiKey !== '') {
            $headers['Authorization'] = 'Bearer ' . $apiKey;
        }

        $extra = $this->config['extra_headers'] ?? [];
        if (is_string($extra) && trim($extra) !== '') {
            try {
                $decoded = Json::decode($extra, true);
                $extra = is_array($decoded) ? $decoded : [];
            } catch (\Throwable) {
                $extra = [];
            }
        }

        if (is_array($extra)) {
            foreach ($extra as $name => $value) {
                if (!is_string($name) || trim($name) === '' || !is_scalar($value)) {
                    continue;
                }
                $headers[$name] = (string)$value;
            }
        }

        return $headers;
    }

    public function getChatEndpoint(): string
    {
        return $this->buildEndpoint('chat_path', '/chat/completions');
    }

    public function getModelsEndpoint(): string
    {
        return $this->buildEndpoint('models_path', '/models');
    }

    public function getEmbeddingsEndpoint(): string
    {
        return $this->buildEndpoint('embeddings_path', '/embeddings');
    }

    public function getBalanceEndpoint(): ?string
    {
        $endpoint = $this->config['balance_endpoint'] ?? $this->config['balance_path'] ?? null;
        if (!is_string($endpoint) || trim($endpoint) === '') {
            return null;
        }

        $endpoint = trim($endpoint);
        if (preg_match('#^https?://#i', $endpoint) === 1) {
            return $endpoint;
        }

        $baseUrl = $this->getBaseUrl();
        if ($baseUrl === '') {
            return $endpoint;
        }

        return $baseUrl . '/' . ltrim($endpoint, '/');
    }

    public function supportsEmbeddings(): bool
    {
        return self::toBool($this->config['supports_embeddings'] ?? true, true);
    }

    /**
     * Дополнительные настройки провайдера (без изменения интерфейса).
     *
     * @return array<string, mixed>
     */
    public function getConfig(): array
    {
        return $this->config;
    }

    /**
     * @param array<string, mixed> $response
     */
    public function normalizeError(array $response): AiGatewayException
    {
        $status = (int)($response['status_code'] ?? $response['statusCode'] ?? $response['status'] ?? $response['http_status'] ?? 0);
        $json = $response['json'] ?? null;
        if (!is_array($json)) {
            $rawForDecode = (string)($response['raw'] ?? $response['body'] ?? $response['content'] ?? '');
            if ($rawForDecode !== '') {
                try {
                    $decoded = Json::decode($rawForDecode, true);
                    $json = is_array($decoded) ? $decoded : null;
                } catch (\Throwable) {
                    $json = null;
                }
            }
            if (!is_array($json) && (
                isset($response['error'])
                || isset($response['message'])
                || isset($response['code'])
                || isset($response['type'])
                || isset($response['detail'])
            )) {
                $json = $response;
            }
        }

        $error = [];
        if (is_array($json)) {
            if (is_array($json['error'] ?? null)) {
                $error = $json['error'];
            } elseif (isset($json['error']) && is_string($json['error'])) {
                $error = ['message' => $json['error']];
            } else {
                $error = $json;
            }
        }

        $transportError = trim((string)($response['transport_error'] ?? ''));
        $message = $this->firstString($error, ['message', 'error_message', 'detail']);
        if ($message === '' && is_array($json)) {
            $message = $this->firstString($json, ['message', 'error_description', 'detail']);
        }
        if ($message === '' && $transportError !== '') {
            $message = $transportError;
        }
        $providerCode = $this->firstString($error, ['code']);
        $type = $this->firstString($error, ['type']);
        if ($providerCode === '' && is_array($json)) {
            $jsonCode = $json['code'] ?? null;
            if (is_scalar($jsonCode)) {
                $providerCode = (string)$jsonCode;
            }
        }

        $message = $this->sanitize($message);
        $errorCode = $this->classify($status, $message, $providerCode, $type, $transportError !== '');

        $rawText = (string)($response['raw'] ?? $response['body'] ?? $response['content'] ?? '');
        $details = [];
        if ($status > 0) {
            $details['http_status'] = $status;
        }
        if ($providerCode !== '') {
            $details['provider_code'] = $this->sanitize($providerCode);
        }
        if ($type !== '') {
            $details['type'] = $this->sanitize($type);
        }
        if ($rawText !== '') {
            $details['response'] = $this->sanitize($rawText);
        }

        return new AiGatewayException(
            $errorCode,
            $message !== '' ? $message : AiGatewayException::defaultMessage($errorCode),
            $status,
            $details,
            (string)($this->config['name'] ?? '') !== '' ? (string)$this->config['name'] : null
        );
    }

    /**
     * Собирает адрес из base_url и пути или возвращает абсолютный URL.
     */
    private function buildEndpoint(string $configKey, string $defaultPath): string
    {
        $path = $this->config[$configKey] ?? $defaultPath;
        $path = is_string($path) && trim($path) !== '' ? trim($path) : $defaultPath;
        if (preg_match('#^https?://#i', $path) === 1) {
            return $path;
        }

        $baseUrl = $this->getBaseUrl();
        if ($baseUrl === '') {
            return $path;
        }

        return $baseUrl . '/' . ltrim($path, '/');
    }

    /**
     * Определяет код ошибки по статусу, коду и тексту ответа провайдера.
     */
    private function classify(int $status, string $message, string $providerCode, string $type, bool $transportError): string
    {
        $code = strtolower(trim($providerCode));
        $typeLower = strtolower(trim($type));
        $text = strtolower($message . ' ' . $code . ' ' . $typeLower);

        $invalidKeyCodes = ['invalid_api_key', 'invalid_authentication', 'authentication_error', 'unauthorized', 'invalid_token'];
        if (
            in_array($code, $invalidKeyCodes, true)
            || in_array($typeLower, $invalidKeyCodes, true)
            || $status === 401
            || str_contains($text, 'invalid api key')
            || str_contains($text, 'incorrect api key')
            || str_contains($text, 'invalid_api_key')
            || str_contains($text, 'недействительный api')
            || str_contains($text, 'неверный api')
        ) {
            return AiGatewayException::CODE_INVALID_API_KEY;
        }

        $fundCodes = ['insufficient_funds', 'insufficient_quota', 'payment_required', 'billing_hard_limit_reached', 'quota_exceeded', 'no_credit'];
        if (
            in_array($code, $fundCodes, true)
            || in_array($typeLower, $fundCodes, true)
            || $status === 402
            || str_contains($text, 'insufficient')
            || str_contains($text, 'quota')
            || str_contains($text, 'not enough')
            || str_contains($text, 'недостаточно средств')
            || str_contains($text, 'баланс')
            || str_contains($text, 'funds')
        ) {
            return AiGatewayException::CODE_INSUFFICIENT_FUNDS;
        }

        if (
            in_array($code, ['model_not_allowed', 'model_not_available', 'model_permission_denied'], true)
            || str_contains($text, 'model_not_allowed')
            || (str_contains($text, 'model') && (str_contains($text, 'not allowed') || str_contains($text, 'not available') || str_contains($text, 'access denied') || str_contains($text, 'недоступна')))
        ) {
            return AiGatewayException::CODE_MODEL_NOT_ALLOWED;
        }

        if (
            in_array($code, ['model_not_found', 'model_does_not_exist'], true)
            || (str_contains($text, 'model') && (str_contains($text, 'not found') || str_contains($text, 'does not exist') || str_contains($text, 'не найдена')))
        ) {
            return AiGatewayException::CODE_MODEL_NOT_FOUND;
        }

        $rateCodes = ['rate_limit_exceeded', 'rate_limit_error', 'too_many_requests', 'rate_limited'];
        if (
            in_array($code, $rateCodes, true)
            || in_array($typeLower, $rateCodes, true)
            || $status === 429
            || str_contains($text, 'rate limit')
            || str_contains($text, 'too many requests')
            || str_contains($text, 'превышен лимит')
        ) {
            return AiGatewayException::CODE_RATE_LIMIT_EXCEEDED;
        }

        if ($status >= 500 || in_array($code, ['server_error', 'internal_error', 'service_unavailable'], true)) {
            return AiGatewayException::CODE_SERVER_ERROR;
        }

        if ($status === 400 || $status === 422 || in_array($code, ['invalid_request', 'invalid_request_error', 'bad_request', 'validation_error'], true)) {
            return AiGatewayException::CODE_INVALID_REQUEST;
        }

        if ($transportError) {
            return AiGatewayException::CODE_NETWORK_ERROR;
        }

        return AiGatewayException::CODE_UNKNOWN;
    }

    /**
     * @param array<string, mixed> $data
     * @param array<int, string> $keys
     */
    private function firstString(array $data, array $keys): string
    {
        foreach ($keys as $key) {
            if (isset($data[$key]) && is_scalar($data[$key])) {
                $value = trim((string)$data[$key]);
                if ($value !== '') {
                    return $value;
                }
            }
        }

        return '';
    }

    /**
     * Убирает ключ и токены из текста, ограничивает длину.
     */
    private function sanitize(string $text): string
    {
        $text = trim($text);
        if ($text === '') {
            return '';
        }

        $apiKey = $this->getApiKey();
        if ($apiKey !== '') {
            $text = str_replace($apiKey, '[скрыто]', $text);
        }
        $text = preg_replace('/Bearer\s+[A-Za-z0-9._\-]+/i', 'Bearer [скрыто]', $text) ?? $text;

        if (mb_strlen($text, 'UTF-8') > 500) {
            $text = mb_substr($text, 0, 500, 'UTF-8') . '…';
        }

        return $text;
    }

    private static function toBool(mixed $value, bool $default): bool
    {
        if (is_bool($value)) {
            return $value;
        }
        if (is_int($value) || is_float($value)) {
            return $value !== 0;
        }
        if (is_string($value)) {
            $normalized = strtolower(trim($value));
            if ($normalized === '') {
                return $default;
            }

            return !in_array($normalized, ['0', 'false', 'no', 'off'], true);
        }

        return $default;
    }
}
