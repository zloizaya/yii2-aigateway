<?php

declare(strict_types=1);

namespace Zloizaya\Yii2AiGateway\Tests\Components;

use PHPUnit\Framework\TestCase;
use Yii;
use yii\base\InvalidConfigException;
use Zloizaya\Yii2AiGateway\components\AiGateway;
use Zloizaya\Yii2AiGateway\components\GatewayConfig;

/**
 * Загрузчик конфигурации: файл, inline-массив, params и значения по умолчанию.
 */
class GatewayConfigTest extends TestCase
{
    public function testDefaultsInlineConfigAndParamsPriority(): void
    {
        $config = GatewayConfig::fromSources(
            null,
            [
                'default_provider' => 'inline',
                'providers' => [
                    'inline' => ['base_url' => 'https://inline.test/v1'],
                ],
            ],
            [
                'default_provider' => 'from-params',
                'default_model' => 'params-model',
            ]
        );

        $this->assertSame('inline', $config->config()['default_provider']);
        $this->assertArrayHasKey('inline', $config->config()['providers']);

        $defaults = $config->settingsDefaults();
        $this->assertSame('from-params', $defaults['default_provider']);
        $this->assertSame('params-model', $defaults['default_model']);
        $this->assertSame('1024', $defaults['default_max_tokens']);
        $this->assertSame('0.7', $defaults['default_temperature']);
        $this->assertSame('86400', $defaults['catalog_ttl']);
    }

    public function testLoadsFileAndMergesInlineConfig(): void
    {
        $file = tempnam(sys_get_temp_dir(), 'aigateway-config-');
        $this->assertIsString($file);
        file_put_contents($file, <<<'PHP'
<?php
return [
    'default_provider' => 'file',
    'providers' => [
        'a' => ['base_url' => 'https://a.test/v1'],
    ],
];
PHP);

        try {
            $config = GatewayConfig::fromSources(
                $file,
                [
                    'providers' => [
                        'b' => ['base_url' => 'https://b.test/v1'],
                    ],
                ],
                []
            );

            $this->assertSame('file', $config->config()['default_provider']);
            $this->assertArrayHasKey('a', $config->config()['providers']);
            $this->assertArrayHasKey('b', $config->config()['providers']);
        } finally {
            @unlink($file);
        }
    }

    public function testMissingFileThrows(): void
    {
        $this->expectException(InvalidConfigException::class);
        GatewayConfig::fromSources(__DIR__ . '/does-not-exist.php');
    }

    public function testForApplicationReadsComponentConfig(): void
    {
        Yii::$app->set('aigateway', [
            'class' => AiGateway::class,
            'config' => [
                'default_provider' => 'component',
                'providers' => [
                    'component' => ['base_url' => 'https://component.test/v1'],
                ],
            ],
        ]);

        try {
            $config = GatewayConfig::forApplication();
            $this->assertSame('component', $config->config()['default_provider']);
            $this->assertArrayHasKey('component', $config->config()['providers']);
        } finally {
            Yii::$app->clear('aigateway');
        }
    }
}
