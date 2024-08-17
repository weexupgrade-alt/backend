<?php

namespace Tests\Unit\Observers;

use App\BulkCommodity;
use App\Commodity;
use App\UniqueCommodity;
use Tests\Unit\UnitTestCase;

class CommodityUpdatedTest extends UnitTestCase
{
    /**
     * 测试一下小包产品变动，对应的大宗产品和唯一表是否会跟着变动
     * 主要考察尺寸重量，状态，是否电池这几块内容
     */
    public function testCommodityUpdated()
    {
        $this->artisan('migrate');
        $unique = factory(UniqueCommodity::class)->create([
            'user_id' => 80000,
            'weight' => 2,
        ]);
        $commodity = factory(Commodity::class)->create([
            'user_id' => 80000,
            'weight' => 1,
            'unique_commodity_id' => $unique->id,
        ]);
        $bulkCommodity = factory(BulkCommodity::class)->create([
            'user_id' => 80000,
            'weight' => 3,
            'unique_commodity_id' => $unique->id,
        ]);

        $commodity = Commodity::query()->find($commodity->id);
        // 修改产品表
        $commodity->weight = 100;
        $commodity->save();

        // 查看唯一表是否进行了对应修改
        $unique->refresh();
        $bulkCommodity->refresh();

        $this->assertEquals(100, $unique->weight);
        $this->assertEquals(100, $bulkCommodity->weight);

        // 修改一下大宗的字段，看下小包他们是否同步进行了修改
        $bulkCommodity->length = 100;
        $bulkCommodity->width = 80;
        $bulkCommodity->height = 60;
        $bulkCommodity->save();

        $commodity->refresh();
        $unique->refresh();

        $this->assertEquals(100, $commodity->length);
        $this->assertEquals(80, $commodity->width);
        $this->assertEquals(60, $commodity->height);

        $this->assertEquals(100, $unique->length);
        $this->assertEquals(80, $unique->width);
        $this->assertEquals(60, $unique->height);

        // 修改下状态， 看一下
        $commodity->state = 'enabled';
        $commodity->hasBattery = false;
        $commodity->save();

        $commodity->state = 'disabled';
        $commodity->hasBattery = true;
        $commodity->save();

        $bulkCommodity->refresh();
        $unique->refresh();

        $this->assertTrue($bulkCommodity->hasBattery);
        $this->assertTrue($unique->hasBattery);

        $this->assertEquals('disabled', $bulkCommodity->state);
        $this->assertEquals('disabled', $unique->state);

        // 禁用变动接口，在来保存试试
        Commodity::$shouldListenToUpdated = false;
        $commodity = Commodity::query()->find($commodity->id);
        $commodity->height = 1;
        $commodity->save();

        $bulkCommodity->refresh();
        $this->assertEquals(60, $bulkCommodity->height);
        $this->assertEquals(60, $unique->height);
        $this->assertEquals(1, $commodity->height);

        // 打开在继续试下
        Commodity::$shouldListenToUpdated = true;
//        $commodity = Commodity::query()->find($commodity->id);
        $commodity->height = 2;
        $commodity->save();

        $bulkCommodity->refresh();
        $unique->refresh();
        $this->assertEquals(2, $bulkCommodity->height);;
        $this->assertEquals(2, $unique->height);
    }
}
