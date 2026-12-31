<?php

declare(strict_types=1);

namespace Zloizaya\Yii2AiGateway\services;

use Zloizaya\Yii2AiGateway\components\AiGatewayClient;
use Zloizaya\Yii2AiGateway\components\AiGatewayException;
use Zloizaya\Yii2AiGateway\components\provider\ProviderRegistry;
use Zloizaya\Yii2AiGateway\models\Setting;

/**
 * Сервис эмбеддингов. Явно отказывает, если провайдер их не поддерживает.
 */
class EmbeddingService
{
    private ProviderRegistry $registry;

    /** @var array<string, mixed> */
    private array $options;

    /** @var callable|null */
    private $transport;

    /**
     * @param array<string, mixed> $options
     */
    public function __construct(ProviderRegistry $registry, array $options = [], ?callable $transport = null)
    {
        $this->registry = $registry;
        $this->options = $options;
        $this->transport = $transport;
    }

    /**
     * Возвращает эмбеддинги от провайдера.
     *
     * @param array<int, string>|string $input
     * @param array<string, mixed> $extra
     * @return array<string, mixed>
     * @throws AiGatewayException
     */
    public function embed(string $model, array|string $input, ?string $provider = null, array $extra = []): array
    {
        $providerName = $provider !== null ? trim($provider) : '';
        if ($providerName === '') {
            $providerName = $this->registry->getDefaultName();
        }

        $providerObject = $this->registry->get($providerName);
        if (!$providerObject->supportsEmbeddings()) {
            throw new AiGatewayException(
                AiGatewayException::CODE_EMBEDDINGS_NOT_SUPPORTED,
                'Провайдер «' . $providerName . '» не поддерживает эмбеддинги.',
                0,
                [],
                $providerName
            );
        }

        $model = trim($model);
        if ($model === '') {
            throw new AiGatewayException(
                AiGatewayException::CODE_INVALID_REQUEST,
                'Не задана модель для эмбеддингов.',
                0,
                [],
                $providerName
            );
        }
        if (is_string($input) && trim($input) === '') {
            throw new AiGatewayException(
                AiGatewayException::CODE_INVALID_REQUEST,
                'Не передан входной текст для эмбеддингов.',
                0,
                [],
                $providerName
            );
        }
        if (is_array($input) && $input === []) {
            throw new AiGatewayException(
                AiGatewayException::CODE_INVALID_REQUEST,
                'Не передан список текстов для эмбеддингов.',
                0,
                [],
                $providerName
            );
        }

        $payload = array_merge($extra, ['model' => $model, 'input' => $input]);
        $clientOptions = array_merge(
            $this->registry->getHttpOptions($providerName),
            $this->options,
            [
                'provider_name' => $providerName,
                'default_model' => $model,
            ]
        );
        $client = new AiGatewayClient($providerObject, $clientOptions, $this->transport);

        return $client->embeddings($payload);
    }

    /**
     * Псевдоним embed() для единообразия с AiGateway::embeddings().
     *
     * @param array<int, string>|string $input
     * @param array<string, mixed> $extra
     * @return array<string, mixed>
     */
    public function embeddings(string $model, array|string $input, ?string $provider = null, array $extra = []): array
    {
        return $this->embed($model, $input, $provider, $extra);
    }
}
