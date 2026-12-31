<?php

declare(strict_types=1);

namespace Zloizaya\Yii2AiGateway\Tests\Components;

use Zloizaya\Yii2AiGateway\components\AiGatewayException;
use Zloizaya\Yii2AiGateway\components\GatewayConfig;
use Zloizaya\Yii2AiGateway\components\provider\OpenAiCompatibleProvider;
use Zloizaya\Yii2AiGateway\components\provider\ProviderRegistry;
use PHPUnit\Framework\TestCase;

/**
 * Реестр провайдеров: загрузка конфига, приоритет ключей, disabled/unknown.
 */
class ProviderRegistryTest extends TestCase
{
    /**
     * @return array<string, mixed>
     */
    private function config(): array
    {
        return [
            'default_provider' => 'alpha',
            'providers' => [
                'alpha' => [
                    'label' => 'Alpha AI',
                    'base_url' => 'https://alpha.test/v1/',
                    'api_key' => 'config-alpha-key',
                    'enabled' => true,
                    'supports_embeddings' => true,
                    'extra_headers' => ['X-Alpha' => '1'],
                ],
                'beta' => [
                    'label' => 'Beta AI',
                    'base_url' => 'https://beta.test/v1',
                    'api_key' => 'config-beta-key',
                    'enabled' => false,
                ],
            ],
        ];
    }

    public function testLoadsEnabledProvidersAndDefault(): void
    {
        $registry = new ProviderRegistry($this->config(), [], []);

        $this->assertSame('alpha', $registry->getDefaultName());
        $provider = $registry->getDefault();
        $this->assertInstanceOf(OpenAiCompatibleProvider::class, $provider);
        $this->assertSame('https://alpha.test/v1', $provider->getBaseUrl());
        $this->assertSame('config-alpha-key', $provider->getApiKey());

        $all = $registry->all();
        $this->assertArrayHasKey('alpha', $all);
        $this->assertArrayNotHasKey('beta', $all);
        $this->assertSame(['alpha', 'beta'], $registry->getNames());
        $this->assertSame($provider, $registry->get('alpha'));
    }

    public function testUnknownProviderThrows(): void
    {
        $registry = new ProviderRegistry($this->config(), [], []);

        try {
            $registry->get('unknown');
            $this->fail('Ожидалось исключение для неизвестного провайдера.');
        } catch (AiGatewayException $e) {
            $this->assertSame(AiGatewayException::CODE_PROVIDER_NOT_FOUND, $e->getErrorCode());
        }
    }

    public function testDisabledProviderThrows(): void
    {
        $registry = new ProviderRegistry($this->config(), [], []);

        try {
            $registry->get('beta');
            $this->fail('Ожидалось исключение для отключённого провайдера.');
        } catch (AiGatewayException $e) {
            $this->assertSame(AiGatewayException::CODE_PROVIDER_DISABLED, $e->getErrorCode());
        }
        $this->assertFalse($registry->isEnabled('beta'));
    }

    public function testKeyPrioritySpecificEnvOverGlobalEnvAndConfig(): void
    {
        $registry = new ProviderRegistry(
            $this->config(),
            [
                'AIGATEWAY_ALPHA_API_KEY' => 'env-specific',
                'AIGATEWAY_API_KEY' => 'env-global',
            ],
            []
        );

        $this->assertSame('env-specific', $registry->get('alpha')->getApiKey());
        $info = $registry->getProviderInfo('alpha');
        $this->assertSame('env', $info['api_key_source']);
        $this->assertStringNotContainsString('env-specific', json_encode($info, JSON_UNESCAPED_UNICODE));
    }

    public function testGlobalEnvKeyBeatsConfig(): void
    {
        $registry = new ProviderRegistry(
            $this->config(),
            ['AIGATEWAY_API_KEY' => 'env-global'],
            []
        );

        $this->assertSame('env-global', $registry->get('alpha')->getApiKey());
    }

    public function testConfigKeyBeatsParamsKey(): void
    {
        $registry = new ProviderRegistry(
            $this->config(),
            [],
            ['providers' => ['alpha' => ['api_key' => 'params-alpha-key']]]
        );

        $this->assertSame('config-alpha-key', $registry->get('alpha')->getApiKey());
        $this->assertSame('config', $registry->getProviderInfo('alpha')['api_key_source']);
    }

    public function testParamsKeyUsedWhenConfigEmpty(): void
    {
        $config = $this->config();
        $config['providers']['alpha']['api_key'] = '';
        $registry = new ProviderRegistry(
            $config,
            [],
            ['providers' => ['alpha' => ['api_key' => 'params-alpha-key']]]
        );

        $this->assertSame('params-alpha-key', $registry->get('alpha')->getApiKey());
        $this->assertSame('params', $registry->getProviderInfo('alpha')['api_key_source']);
    }

    public function testNoKeyMarksNotConfigured(): void
    {
        $config = $this->config();
        $config['providers']['alpha']['api_key'] = '';
        $registry = new ProviderRegistry($config, [], []);

        $this->assertSame('', $registry->get('alpha')->getApiKey());
        $info = $registry->getProviderInfo('alpha');
        $this->assertSame('none', $info['api_key_source']);
        $this->assertFalse($info['api_key_configured']);
        $this->assertSame('—', $info['api_key_mask']);
    }

    public function testParamsOverrideDefaultProviderAndEnvOverridesAll(): void
    {
        $config = $this->config();
        $config['providers']['beta']['enabled'] = true;

        $paramsRegistry = new ProviderRegistry($config, [], ['default_provider' => 'beta']);
        $this->assertSame('beta', $paramsRegistry->getDefaultName());

        $envRegistry = new ProviderRegistry($config, ['AIGATEWAY_PROVIDER' => 'alpha'], ['default_provider' => 'beta']);
        $this->assertSame('alpha', $envRegistry->getDefaultName());
    }

    public function testOverridesChangeNonSecretSettings(): void
    {
        $registry = new ProviderRegistry($this->config(), [], [], [
            'alpha' => [
                'base_url' => 'https://override.test/v1/',
                'enabled' => true,
                'supports_embeddings' => false,
                'extra_headers' => ['X-Override' => 'yes'],
            ],
        ]);

        $provider = $registry->get('alpha');
        $this->assertSame('https://override.test/v1', $provider->getBaseUrl());
        $this->assertFalse($provider->supportsEmbeddings());
        $headers = $provider->buildHeaders();
        $this->assertSame('yes', $headers['X-Override']);
        $this->assertSame('1', $headers['X-Alpha']);

        $disabled = new ProviderRegistry($this->config(), [], [], [
            'alpha' => ['enabled' => false],
        ]);
        $this->assertFalse($disabled->isEnabled('alpha'));
        $this->assertSame([], $disabled->all());
    }

    public function testEnvBaseUrlOverridesDefaultProvider(): void
    {
        $registry = new ProviderRegistry(
            $this->config(),
            ['AIGATEWAY_BASE_URL' => 'https://env-gateway.test/v1/'],
            []
        );

        $this->assertSame('https://env-gateway.test/v1', $registry->getDefault()->getBaseUrl());
        $this->assertSame('https://beta.test/v1', $registry->getProviderInfo('beta')['base_url']);
    }

    public function testBundledExampleConfigIsValid(): void
    {
        $gatewayConfig = GatewayConfig::fromSources(dirname(__DIR__, 2) . '/config/aigateway.php.dist');
        $registry = new ProviderRegistry($gatewayConfig->config(), [], $gatewayConfig->params());
        $info = $registry->getProviderInfo('openai');

        $this->assertSame('https://api.openai.com/v1', $info['base_url']);
        $this->assertSame('openai', $registry->getDefaultName());
        $this->assertSame(OpenAiCompatibleProvider::class, $info['class']);
        $this->assertArrayNotHasKey('api_key', $info);
        $this->assertTrue($info['default']);
    }

    public function testInvalidProviderClassThrowsConfigError(): void
    {
        $config = [
            'default_provider' => 'bad',
            'providers' => [
                'bad' => [
                    'class' => \stdClass::class,
                    'base_url' => 'https://bad.test/v1',
                ],
            ],
        ];
        $registry = new ProviderRegistry($config, [], []);

        try {
            $registry->get('bad');
            $this->fail('Ожидалось исключение конфигурации.');
        } catch (AiGatewayException $e) {
            $this->assertSame(AiGatewayException::CODE_PROVIDER_CONFIG_ERROR, $e->getErrorCode());
        }
    }
}
