<?php

declare(strict_types=1);

namespace Zloizaya\Yii2AiGateway\components\provider;

use Zloizaya\Yii2AiGateway\components\AiGatewayException;

/**
 * Контракт провайдера OpenAI-совместимого ИИ-шлюза.
 *
 * Все адреса, ключи и особенности конкретного сервиса приходят из конфигурации.
 */
interface AiGatewayProviderInterface
{
    /**
     * Базовый адрес API (без завершающего слэша).
     */
    public function getBaseUrl(): string;

    /**
     * API-ключ, уже разрешённый с учётом приоритета env → config → params.
     */
    public function getApiKey(): string;

    /**
     * Заголовки HTTP-запроса.
     *
     * @return array<string, string>
     */
    public function buildHeaders(): array;

    /**
     * Полный адрес чата.
     */
    public function getChatEndpoint(): string;

    /**
     * Полный адрес списка моделей.
     */
    public function getModelsEndpoint(): string;

    /**
     * Полный адрес эмбеддингов.
     */
    public function getEmbeddingsEndpoint(): string;

    /**
     * Поддерживает ли провайдер эмбеддинги.
     */
    public function supportsEmbeddings(): bool;

    /**
     * Адрес запроса баланса или null, если отдельного метода нет.
     */
    public function getBalanceEndpoint(): ?string;

    /**
     * Преобразует ответ провайдера с ошибкой в типизированное исключение.
     *
     * Ожидаемые ключи $response: status_code (int), json (array|null), raw (string).
     *
     * @param array<string, mixed> $response
     */
    public function normalizeError(array $response): AiGatewayException;
}
