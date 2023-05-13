<?php

namespace Tests\Feature\Models;

use App\AdminRole;
use App\AdminUser;
use App\BulkWarehouseEntry;
use App\WarehouseEntry;
use Carbon\Carbon;
use Database\Seeders\AdminUserSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\FeatureTestCase;
use Tests\TestCase;

class BulkWarehouseEntryTest extends FeatureTestCase
{
    use DatabaseTransactions;

    /**
     * 测试 doPutAway 方法
     */
    public function testValidBeforePutAway()
    {
        $this->mock("user_panel", function ($mock) {
            $mock->shouldReceive('pushUser')->withAnyArgs();
        });
        $bulkEntry = factory(BulkWarehouseEntry::class)->create([
            'container_standard' => 'abc',
        ]);

        // 断言货柜规格不对
        $bulkEntry->state = WarehouseEntry::STATE_ON_SHELVES;
        $valid_result = $bulkEntry->validBeforePutAway(false, false, 1, 'def');
        $this->assertFalse($valid_result[0]);
        $this->assertStringContainsString("该入库单已上架且设置货柜规格为", $valid_result[1]);

        // 断言 入库单已上架且为转运，不可修改为非转运
        $bulkEntry->is_transport = true;
        $valid_result = $bulkEntry->validBeforePutAway(false, false, 1, 'abc');
        $this->assertFalse($valid_result[0]);
        $this->assertEquals("该入库单已上架且为转运，不可修改为非转运", $valid_result[1]);

        // 断言 该入库单已上架且为卡车批次，不可重复上架
        $bulkEntry->is_truck = true;
        $valid_result = $bulkEntry->validBeforePutAway(true, true, 1, 'abc');
        $this->assertFalse($valid_result[0]);
        $this->assertEquals("该入库单已上架且为卡车批次，不可重复上架", $valid_result[1]);

        // 断言，整柜情况下，必填货柜
        $bulkEntry->entry_type = BulkWarehouseEntry::TYPE_FULL;
        $bulkEntry->state = WarehouseEntry::STATE_SHIPPING;
        $valid_result = $bulkEntry->validBeforePutAway(true, true, 1, null);
        $this->assertFalse($valid_result[0]);
        $this->assertEquals("货柜规格必填", $valid_result[1]);

        // 实到卡板数校验
        $bulkEntry->entry_type = BulkWarehouseEntry::TYPE_EXPRESS;
        $valid_result = $bulkEntry->validBeforePutAway(true, false, null, null);
        $this->assertFalse($valid_result[0]);
        $this->assertEquals("实到卡板数必填", $valid_result[1]);

        $bulkEntry->entry_type = BulkWarehouseEntry::TYPE_EXPRESS;
        $valid_result = $bulkEntry->validBeforePutAway(false, false, 1, null);
        $this->assertFalse($valid_result[0]);
        $this->assertEquals("非卡车批次不可填写实到卡板数", $valid_result[1]);
    }
}
