<?php

namespace Tests\Unit\Services\Business\AsyncTask\ExcelWriter\Service\Inbound;

use App\Commodity;
use App\InboundOrder;
use App\InboundOrderBox;
use App\InboundOrderBoxItem;
use App\Services\Business\AsyncTask\ExcelWriter\Service\Inbound\InboundOrderWriter;
use App\Warehouse;
use Tests\TestCase;

class InboundOrderWriterTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
    }

    /**
     * 测试导出数据 - 包含各种SKU场景
     * @dataProvider exportSkuDataProvider
     */
    public function testTransform($commoditiesData, $expectedSkuString)
    {
        $warehouse = factory(Warehouse::class)->create();
        $inboundOrder = factory(InboundOrder::class)->create([
            'warehouse_id' => $warehouse->id,
            'user_id' => $this->user->id,
        ]);
        $box = factory(InboundOrderBox::class)->create([
            'entry_id' => $inboundOrder->id,
        ]);

        foreach ($commoditiesData as $item) {
            $sku = $item['sku'];
            $count = $item['count'];
            $commodity = Commodity::where('user_id', $this->user->id)->where('SKU', $sku)->first();
            
            if (!$commodity) {
                $commodity = factory(Commodity::class)->create([
                    'user_id' => $this->user->id,
                    'SKU' => $sku,
                ]);
            }
            factory(InboundOrderBoxItem::class)->create([
                'box_id' => $box->id,
                'commodity_id' => $commodity->id,
                'count' => $count,
            ]);
        }
        $writer = new InboundOrderWriter([$inboundOrder], 'test_export');
        $data = $writer->toDataArray();

        // 0: 仓库, 1: ASN编码, 2: 发货类型, 3: 状态, 4: 是否转运, 5: 至美通承运, 6: 计划数量, 7: 实到数量, 8: 运单号/柜号, 9: 头程商品
        $actualSkuString = $data[0][9];

        if (is_array($expectedSkuString)) {
            // 检查每个部分是否存在
            foreach ($expectedSkuString as $expectedPart) {
                $this->assertStringContainsString($expectedPart, $actualSkuString);
            }
        } else {
            $this->assertEquals($expectedSkuString, $actualSkuString);
        }
    }

    public function exportSkuDataProvider(): array
    {
        return [
            'single_sku' => [
                [
                    ['sku' => 'SKU001', 'count' => 10],
                ],
                'SKU001*10;',
            ],
            'multiple_different_skus' => [
                [
                    ['sku' => 'SKU001', 'count' => 10],
                    ['sku' => 'SKU002', 'count' => 5],
                ],
                ['SKU001*10;', 'SKU002*5;'],
            ],
            'multiple_same_skus' => [
                [
                    ['sku' => 'SKU001', 'count' => 10],
                    ['sku' => 'SKU001', 'count' => 20],
                ],
                'SKU001*30;',
            ],
            'empty_sku' => [
                [
                    ['sku' => '', 'count' => 15],
                    ['sku' => '', 'count' => 5],
                ],
                '20;',
            ],
            'mixed_items' => [
                [
                    ['sku' => 'SKU001', 'count' => 10],
                    ['sku' => 'SKU001', 'count' => 5],
                    ['sku' => '', 'count' => 7],
                    ['sku' => '', 'count' => 3],
                ],
                ['SKU001*15;', '10;'],
            ],
        ];
    }
}
