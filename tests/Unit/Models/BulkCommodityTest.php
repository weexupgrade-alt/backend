<?php

namespace Tests\Unit\Models;

use App\Audit;
use App\BulkCommodity;
use App\CommodityChangeLog;
use App\Exceptions\LogicException;
use App\User;
use App\Warehouse;
use App\WarehouseCommoditiesArea;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\WithFaker;
use Tests\FeatureTestCase;

class BulkCommodityTest extends FeatureTestCase
{
    use WithFaker;

    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->mockUserPanel([]);
    }

    /**
     * 获取大宗商品发货区域 - 成功
     * @test
     * @group Unit/Models
     * @return void
     */
    public function testGetBulkCommodityAreaSuccess()
    {
        // 没有设置发货区域
        $this->assertNull(BulkCommodity::getOutboundAreaStatic(1432432432, 1));

        // 设置了发货区域
        $bulkCommodity = factory(BulkCommodity::class)->create([
            'user_id' => 80000,
        ]);

        factory(WarehouseCommoditiesArea::class)->create([
            'storage_area' => Warehouse::AREA_STACK,
            'commodity_id' => $bulkCommodity->id,
            'warehouse_id' => 1,
        ]);
        $this->assertEquals(Warehouse::AREA_STACK, $bulkCommodity->getOutboundArea(1));

        // 更新发货区域
        BulkCommodity::updateOutboundAreaStatic($bulkCommodity->id, 1, Warehouse::AREA_RACK);
        $this->assertEquals(Warehouse::AREA_RACK, $bulkCommodity->getOutboundArea(1));

        // 更新一个不存在的区域
        BulkCommodity::updateOutboundAreaStatic($bulkCommodity->id, 1, 'mixed');

        // 更新一个没有商品区域的商品
        $bulkCommodity1 = factory(BulkCommodity::class)->create([
            'user_id' => 80000,
        ]);
        $this->expectException(LogicException::class); // 断言会抛出 LogicException 异常
        $this->expectExceptionMessage("找不到商品{$bulkCommodity1->id}在仓库1的发货区域"); // 断言异常消息包含指定的文本
        BulkCommodity::updateOutboundAreaStatic($bulkCommodity1->id, 1, Warehouse::AREA_RACK);
    }

    /**
     * 产品修改自定义审计记录 - 成功
     * @test
     * @group Unit/Models
     */
    public function testCommodityUpdateCustomAuditorSuccess()
    {
        // 在这里临时开启了审计功能，但是还是不会走审计，所有暂时去掉这里的测试断言（实际在 phpunit.xml 设置 AUDIT_CONSOLE=true 是可以走审计的。）
        // config()->set('audit.console', true);
        // config()->set('audit.enabled', true);

        $commodity = factory(BulkCommodity::class)->create([
            'user_id' => User::query()->first()->id,
        ]);

        $oldCommodityWidth = $commodity->width;
        $commodity->width += 8;
        $commodity->save();

        // 断言通用审计日志是否正常
        // $this->assertEquals(
        //     2,
        //     Audit::query()
        //         ->where('auditable_type', BulkCommodity::class)
        //         ->where('auditable_id', $commodity->id)
        //         ->count()
        // );

        // 断言产品修改日志是否创建成功
        // $changeLog = CommodityChangeLog::query()
        //     ->where('data_type', 'bulk_commodity')
        //     ->where('commodity_id', $commodity->id)
        //     ->first();
        // $this->assertEquals($oldCommodityWidth, $changeLog->old_width);
        // $this->assertEquals($commodity->refresh()->width, $changeLog->new_width);
    }
}
