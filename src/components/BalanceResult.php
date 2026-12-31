<?php

declare(strict_types=1);

namespace Zloizaya\Yii2AiGateway\components;

/**
 * Результат проверки баланса/доступности провайдера.
 */
final class BalanceResult
{
    /**
     * @param array<string, mixed> $details
     */
    public function __construct(
        public readonly bool $ok,
        public readonly string $provider,
        public readonly string $method,
        public readonly ?float $balance = null,
        public readonly ?string $currency = null,
        public readonly string $message = '',
        public readonly ?string $code = null,
        public readonly ?int $httpStatus = null,
        public readonly array $details = []
    ) {
    }

    /**
     * @param array<string, mixed> $details
     */
    public static function success(
        string $provider,
        string $method,
        ?float $balance = null,
        ?string $currency = null,
        string $message = '',
        array $details = []
    ): self {
        return new self(true, $provider, $method, $balance, $currency, $message, null, 200, $details);
    }

    /**
     * @param array<string, mixed> $details
     */
    public static function failure(
        string $provider,
        string $method,
        string $code,
        string $message = '',
        ?int $httpStatus = null,
        array $details = []
    ): self {
        return new self(
            false,
            $provider,
            $method,
            null,
            null,
            $message !== '' ? $message : AiGatewayException::defaultMessage($code),
            $code,
            $httpStatus,
            $details
        );
    }

    /**
     * Восстанавливает результат из кэша.
     *
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            (bool)($data['ok'] ?? false),
            (string)($data['provider'] ?? ''),
            (string)($data['method'] ?? ''),
            isset($data['balance']) ? (float)$data['balance'] : null,
            isset($data['currency']) ? (string)$data['currency'] : null,
            (string)($data['message'] ?? ''),
            isset($data['code']) ? (string)$data['code'] : null,
            isset($data['http_status']) ? (int)$data['http_status'] : null,
            is_array($data['details'] ?? null) ? $data['details'] : []
        );
    }

    public function isOk(): bool
    {
        return $this->ok;
    }

    public function getBalance(): ?float
    {
        return $this->balance;
    }

    public function getCode(): ?string
    {
        return $this->code;
    }

    public function getMessage(): string
    {
        return $this->message;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'ok' => $this->ok,
            'provider' => $this->provider,
            'method' => $this->method,
            'balance' => $this->balance,
            'currency' => $this->currency,
            'message' => $this->message,
            'code' => $this->code,
            'http_status' => $this->httpStatus,
            'details' => $this->details,
        ];
    }
}
