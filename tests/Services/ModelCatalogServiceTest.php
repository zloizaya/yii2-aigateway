<?php

declare(strict_types=1);

namespace Zloizaya\Yii2AiGateway\Tests\Services;

use Zloizaya\Yii2AiGateway\services\ModelCatalogService;
use PHPUnit\Framework\TestCase;
use yii\helpers\Json;

/**
 * Парсинг каталога моделей и выбор по критериям/цене/контексту (без БД).
 */
class ModelCatalogServiceTest extends TestCase
{
    public function testParsesOpenAiCompatibleResponse(): void
    {
        $rows = ModelCatalogService::parseModelsResponse([
            'object' => 'list',
            'data' => [
                [
                    'id' => 'model-one',
                    'name' => 'Model One',
                    'pricing' => ['prompt' => '0.1', 'completion' => '0.2'],
                    'context_length' => 8192,
                ],
                [
                    'id' => 'model-two',
                    'price_in' => 10,
                    'price_out' => 20,
                    'context_window' => 4096,
                ],
                ['id' => 'model-three'],
                ['id' => 'model-one', 'name' => 'Duplicate'],
                ['name' => 'без id'],
                'model-four',
            ],
        ], 'acme');

        $this->assertCount(4, $rows);
        $this->assertSame('acme', $rows[0]['provider']);
        $this->assertSame('model-one', $rows[0]['model_id']);
        $this->assertSame('Model One', $rows[0]['name']);
        $this->assertSame(8192, $rows[0]['context_length']);
        $this->assertSame(
            ['prompt' => '0.1', 'completion' => '0.2'],
            Json::decode((string)$rows[0]['pricing_json'], true)
        );
        $this->assertSame('model-two', $rows[1]['model_id']);
        $this->assertSame('model-two', $rows[1]['name']);
        $this->assertSame(4096, $rows[1]['context_length']);
        $this->assertSame(['price_in' => 10, 'price_out' => 20], Json::decode((string)$rows[1]['pricing_json'], true));
        $this->assertNull($rows[2]['pricing_json']);
        $this->assertNull($rows[2]['context_length']);
        $this->assertSame('model-four', $rows[3]['model_id']);
        $this->assertSame('model-four', $rows[3]['name']);
    }

    public function testParsesModelsKeyAndTopLevelListAndEmpty(): void
    {
        $rows = ModelCatalogService::parseModelsResponse([
            'models' => [
                ['model' => 'm-a', 'display_name' => 'A', 'max_context_length' => '1000'],
            ],
        ], 'p');

        $this->assertCount(1, $rows);
        $this->assertSame('m-a', $rows[0]['model_id']);
        $this->assertSame('A', $rows[0]['name']);
        $this->assertSame(1000, $rows[0]['context_length']);

        $listRows = ModelCatalogService::parseModelsResponse([
            ['id' => 'x'],
            ['id' => 'y'],
        ], 'p');
        $this->assertCount(2, $listRows);

        $this->assertSame([], ModelCatalogService::parseModelsResponse(['data' => 'bad'], 'p'));
        $this->assertSame([], ModelCatalogService::parseModelsResponse([], 'p'));
    }

    public function testCacheFreshness(): void
    {
        $now = 1_000_000;
        $this->assertTrue(ModelCatalogService::isCacheFresh($now - 100, 86400, $now));
        $this->assertFalse(ModelCatalogService::isCacheFresh($now - 86401, 86400, $now));
        $this->assertFalse(ModelCatalogService::isCacheFresh(null, 86400, $now));
        $this->assertFalse(ModelCatalogService::isCacheFresh($now, 0, $now));
    }

    public function testSelectsModelByPriceContextAndQuery(): void
    {
        $items = [
            [
                'model_id' => 'cheap-fast',
                'name' => 'Cheap Fast',
                'pricing_json' => '{"price_in":1,"price_out":2}',
                'context_length' => 4096,
            ],
            [
                'model_id' => 'balanced',
                'name' => 'Balanced',
                'pricing_json' => '{"price_in":10,"price_out":20}',
                'context_length' => 8192,
            ],
            [
                'model_id' => 'long-context',
                'name' => 'Long Context',
                'pricing_json' => '{"price_in":50,"price_out":50}',
                'context_length' => 32000,
            ],
        ];

        $this->assertSame('cheap-fast', ModelCatalogService::selectFromItems($items)['model_id'] ?? null);
        $this->assertSame('long-context', ModelCatalogService::selectFromItems($items, ['sort' => 'context_desc'])['model_id'] ?? null);
        $this->assertSame('cheap-fast', ModelCatalogService::selectFromItems($items, ['query' => 'cheap'])['model_id'] ?? null);
        $this->assertSame('balanced', ModelCatalogService::selectFromItems($items, ['min_context' => 8000])['model_id'] ?? null);
        $this->assertSame('cheap-fast', ModelCatalogService::selectFromItems($items, ['max_price_in' => 5])['model_id'] ?? null);
        $this->assertSame('cheap-fast', ModelCatalogService::selectFromItems($items, ['max_price' => 5])['model_id'] ?? null);
        $this->assertSame('long-context', ModelCatalogService::selectFromItems($items, ['min_context' => 10000])['model_id'] ?? null);
        $this->assertNull(ModelCatalogService::selectFromItems($items, ['query' => 'несуществующая']));
        $this->assertNull(ModelCatalogService::selectFromItems([], []));
        $this->assertSame('balanced', ModelCatalogService::selectFromItems($items, ['sort' => 'name', 'min_context' => 8000])['model_id'] ?? null);
    }
}
