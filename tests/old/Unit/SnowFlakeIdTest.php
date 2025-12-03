<?php

namespace Tests\Unit;

use App\ChargeOrder;
use App\DeprecatedUserManagerProfit;
use App\DeprecatedUserStatement;
use App\EventLog;
use App\Manifest;
use App\ProfitRecord;
use App\ReconcileLog;
use App\ReturnPlanEntryError;
use App\Setting;
use App\SmsCode;
use App\UserArrearageNotice;
use App\UserBill;
use App\UserEmployee;
use App\UserEmployeeRole;
use App\Warehouse;
use App\WarehouseStorage;
use App\WarehouseStorageBoxCommodity;
use Tests\old\TestCase;

/**
 * 测试雪花算法
 */
class SnowFlakeIdTest extends TestCase
{
    public function testAccountChargeOrders()
    {
        $item = factory(ChargeOrder::class)->create(['user_id' => 81001]);
    }


    public function testBulkWarehouseStorage()
    {
        $bulkWarehouseStorage = factory(WarehouseStorage::class)->create([
            'warehouse_id' => 1,
            'type' => 'truck'
        ]);
    }


    public function testEventLog()
    {
        $item = factory(EventLog::class)->create();
    }


    public function testManifest()
    {
        $item = factory(Manifest::class)->create();
    }

    public function testProfitRecord()
    {
        $item = factory(ProfitRecord::class)->create();
    }

    public function testReconcileLogs()
    {
        $item = factory(ReconcileLog::class)->create();
    }

    public function testReturnPlanEntryErrors()
    {
        $item = factory(ReturnPlanEntryError::class)->create([
            'user_id' => 81001,
            'entry_id' => 1532528752908523,
            'tracking' => 532809
        ]);
    }

    public function testSettings()
    {
        $item = factory(Setting::class)->create();
    }

    public function testSmsCode()
    {
        $item = factory(SmsCode::class)->create();
    }


    public function testUserArrearageNotice()
    {
        $item = factory(UserArrearageNotice::class)->create();
    }
    public function testUserBill()
    {
        $item = factory(UserBill::class)->create();
    }

    public function testUserManagerProfit()
    {
        $item = factory(DeprecatedUserManagerProfit::class)->create();
    }

    public function testUserStatement()
    {
        $item = factory(DeprecatedUserStatement::class)->create(['user_id' => 81001]);
    }

    public function testWarehouse()
    {
        $item = factory(Warehouse::class)->create();
    }

    public function testWarehousesStorageCommodities()
    {
        $item = factory(WarehouseStorageBoxCommodity::class)->create(['commodity_id' => 32845034822342]);
        $item = factory(WarehouseStorage::class)->create(['commodity_id' => 32845034822342]);
    }

    public function testUserEmployee()
    {
        $role = factory(UserEmployeeRole::class)->create(['user_id' => 81001]);
        $item = factory(UserEmployee::class)->create(['role_id' => $role->id, 'user_id' => 81001]);
    }

    public function test2030SnowflakeId()
    {
        // 创建一个能够模拟2030年的Snowflake实例
        $snowflakeClass = new class (config('snowflake.datacenter_id', 1), config('snowflake.worker_id', 1)) extends \Godruoyi\Snowflake\Snowflake {
            public function getCurrentMillisecond(): int
            {
                // 模拟2030年1月1日的时间戳
                return strtotime('2030-01-01 12:00:00') * 1000;
            }
        };

        // 设置序列解析器
        $snowflakeClass->setSequenceResolver(new \Godruoyi\Snowflake\RandomSequenceResolver());

        // 生成2030年的雪花ID
        $future2030Id = $snowflakeClass->id();

        // 断言ID长度为19位
        $this->assertEquals(19, strlen((string)$future2030Id));

        // 创建OutboundOrder实例并赋值雪花ID
        $outboundOrder = factory(\App\OutboundOrder::class)->create();
        $outboundOrder->id = $future2030Id;
        $outboundOrder->save();
        $outboundOrder->refresh();

        // 断言ID成功赋值, 也就是能存储19位的ID
        $this->assertEquals($future2030Id, $outboundOrder->id);
    }
}
