<?php

namespace Tests\Unit\Models;

use App\OutboundOrder;
use App\Services\Charge\ChargeItem;
use App\Services\Charge\Manager\ChargeManager;
use Illuminate\Support\Facades\Redis;
use Tests\TestCase;

class ChargeManagerTest extends TestCase
{
    /**
     * @test
     * @group test-convert-specific-keys-to-string
     * @return void
     */
    public function testConvertSpecificKeysToStrings()
    {
        $meta = [
            'sum' => 11,
            'items' => [
                [
                    'base' => 11,
                    'name' => '测试费用',
                    'price' => 11,
                    'logMeta' => [
                        [
                            'charge' => 11,
                            'commodity_id' => 123345345345345,
                            'batch_id' => 324234234,
                            'item_id' => 123123123123123,
                            'name' => 'zpc'
                        ]
                    ],
                    'commodity_id' => [
                        'batch_id' => 234564565,
                    ],
                ]
            ],
        ];

        $chargeManager = new ChargeManager(null);

        $meta = $chargeManager->convertSpecificKeysToStrings($meta);

        // 查看类型是否都转换过来了
        $this->assertTrue(is_string($meta['items'][0]['logMeta'][0]['commodity_id']));
        $this->assertTrue(is_string($meta['items'][0]['logMeta'][0]['batch_id']));
        $this->assertTrue(is_string($meta['items'][0]['logMeta'][0]['item_id']));
        $this->assertTrue(is_string($meta['items'][0]['commodity_id']['batch_id']));
    }

    public function testComparePriceTables()
    {
        $order = new OutboundOrder();
        $chargeManager = new ChargeManager($order);
        $priceTable = [
            new ChargeItem('TEST_NAME1', 1),
            new ChargeItem('TEST_NAME2', 2),
        ];
        $redisKey = 'PRICE_TABLE_COMPARE_REDIS_KEY';
        Redis::set($redisKey, null);
        $this->invokePrivateMethod($chargeManager, "comparePriceTables", [$priceTable,[]]);

        $redisVal = Redis::get($redisKey);
        $this->assertEmpty($redisVal);

        $this->invokePrivateMethod($chargeManager, "comparePriceTables", [$priceTable,$priceTable]);

        $redisVal = Redis::get($redisKey);
        $this->assertNotEmpty($redisVal);
    }
}
