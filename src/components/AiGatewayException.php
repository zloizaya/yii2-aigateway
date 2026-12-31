<?php

declare(strict_types=1);

namespace Zloizaya\Yii2AiGateway\components;

use RuntimeException;
use Throwable;

/**
 * Типизированная ошибка ИИ-шлюза.
 *
 * Сообщение и детали не должны содержать API-ключи и полные тексты промптов.
 */
final class AiGatewayException extends RuntimeException
{
    public const CODE_NOT_CONFIGURED = 'not_configured';
    public const CODE_PROVIDER_NOT_FOUND = 'provider_not_found';
    public const CODE_PROVIDER_DISABLED = 'provider_disabled';
    public const CODE_PROVIDER_CONFIG_ERROR = 'provider_config_error';
    public const CODE_INVALID_REQUEST = 'invalid_request';
    public const CODE_INVALID_API_KEY = 'invalid_api_key';
    public const CODE_INSUFFICIENT_FUNDS = 'insufficient_funds';
    public const CODE_MODEL_NOT_ALLOWED = 'model_not_allowed';
    public const CODE_MODEL_NOT_FOUND = 'model_not_found';
    public const CODE_RATE_LIMIT_EXCEEDED = 'rate_limit_exceeded';
    public const CODE_SERVER_ERROR = 'server_error';
    public const CODE_NETWORK_ERROR = 'network_error';
    public const CODE_INVALID_RESPONSE = 'invalid_response';
    public const CODE_EMBEDDINGS_NOT_SUPPORTED = 'embeddings_not_supported';
    public const CODE_BALANCE_UNAVAILABLE = 'balance_unavailable';
    public const CODE_UNKNOWN = 'unknown_error';

    private string $errorCode;

    private int $httpStatus;

    /** @var array<string, mixed> */
    private array $details;

    private ?string $provider;

    /**
     * @param array<string, mixed> $details Безопасные для журнала детали (без секретов)
     */
    public function __construct(
        string $errorCode,
        string $message = '',
        int $httpStatus = 0,
        array $details = [],
        ?string $provider = null,
        ?Throwable $previous = null
    ) {
        $this->errorCode = $errorCode !== '' ? $errorCode : self::CODE_UNKNOWN;
        $this->httpStatus = max(0, $httpStatus);
        $this->details = $details;
        $this->provider = $provider;

        $text = trim($message);
        if ($text === '') {
            $text = self::defaultMessage($this->errorCode);
        }

        parent::__construct($text, $this->httpStatus, $previous);
    }

    /**
     * Машинный код ошибки (например, insufficient_funds).
     */
    public function getErrorCode(): string
    {
        return $this->errorCode;
    }

    /**
     * HTTP-статус ответа провайдера (0 — сеть/конфигурация).
     */
    public function getHttpStatus(): int
    {
        return $this->httpStatus;
    }

    /**
     * Безопасные детали ошибки для журнала и ответа CLI.
     *
     * @return array<string, mixed>
     */
    public function getDetails(): array
    {
        return $this->details;
    }

    /**
     * Имя провайдера, если известно.
     */
    public function getProvider(): ?string
    {
        return $this->provider;
    }

    /**
     * Имеет ли смысл повторять запрос.
     */
    public function isRetryable(): bool
    {
        return in_array($this->errorCode, [
            self::CODE_RATE_LIMIT_EXCEEDED,
            self::CODE_SERVER_ERROR,
            self::CODE_NETWORK_ERROR,
        ], true) || $this->httpStatus >= 500;
    }

    /**
     * Сообщение по умолчанию для известного кода.
     */
    public static function defaultMessage(string $errorCode): string
    {
        return match ($errorCode) {
            self::CODE_NOT_CONFIGURED => 'Провайдер ИИ не настроен: не задан адрес API или ключ.',
            self::CODE_PROVIDER_NOT_FOUND => 'Провайдер ИИ не найден в конфигурации.',
            self::CODE_PROVIDER_DISABLED => 'Провайдер ИИ отключён в настройках.',
            self::CODE_PROVIDER_CONFIG_ERROR => 'Некорректная конфигурация провайдера ИИ.',
            self::CODE_INVALID_REQUEST => 'Некорректный запрос к ИИ-шлюзу.',
            self::CODE_INVALID_API_KEY => 'Недействительный API-ключ провайдера.',
            self::CODE_INSUFFICIENT_FUNDS => 'Недостаточно средств на счёте провайдера.',
            self::CODE_MODEL_NOT_ALLOWED => 'Модель недоступна для данного ключа.',
            self::CODE_MODEL_NOT_FOUND => 'Модель не найдена у провайдера.',
            self::CODE_RATE_LIMIT_EXCEEDED => 'Превышен лимит запросов к провайдеру.',
            self::CODE_SERVER_ERROR => 'Ошибка на стороне провайдера.',
            self::CODE_NETWORK_ERROR => 'Не удалось связаться с провайдером.',
            self::CODE_INVALID_RESPONSE => 'Провайдер вернул некорректный ответ.',
            self::CODE_EMBEDDINGS_NOT_SUPPORTED => 'Провайдер не поддерживает эмбеддинги.',
            self::CODE_BALANCE_UNAVAILABLE => 'Не удалось проверить баланс провайдера.',
            default => 'Ошибка ИИ-шлюза.',
        };
    }
}
