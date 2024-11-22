<?php

namespace Tests\Unit;

use App\ChargeOrder;
use App\Address;
use App\OutboundOrderPickingBatch;
use App\Commodity;
use App\BulkCommodityDiscardRecord;
use App\OutboundOrderDeliveryBoxItem;
use App\OutboundOrderDeliveryTempBox;
use App\OutboundOrderDeliveryTempItem;
use App\BulkPackingMaterial;
use App\EventLog;
use App\Http\Controllers\Home\UserEmployeeRolesController;
use App\InventoryCheck;
use App\Manifest;
use App\MwsAccount;
use App\ProfitRecord;
use App\ReconcileLog;
use App\ReturnPlanEntryError;
use App\Setting;
use App\ShopifyToken;
use App\SmsCode;
use App\StatisticalData;
use App\UserArrearageNotice;
use App\UserBill;
use App\UserEmployee;
use App\UserEmployeeRole;
use App\DeprecatedUserManagerProfit;
use App\DeprecatedUserStatement;
use App\Warehouse;
use App\WarehouseStorage;
use App\WarehouseStorageBoxCommodity;
use Tests\TestCase;

/**
 * 测试雪花算法
 */
class SnowFlakeIdTest extends TestCase
{
    public function testAccountChargeOrders()
    {
        $item = factory(ChargeOrder::class)->create(['user_id' => 81001]);
    }

//    public function testAddress()
//    {
//        $item = factory(Address::class)->create();
//        dd($item);
//    }

    public function testBatchOutboundOrders()
    {
        $item = factory(OutboundOrderPickingBatch::class)->create();
    }

    public function testBulkCommodityDiscardRecord()
    {
        $item = factory(BulkCommodityDiscardRecord::class)->create();
    }

    public function testBulkOutboundOrderDelivery()
    {
        //        $boxitem = factory(BulkOutboundOrderDeliveryBoxItem::class)->create([
        //            'commodity_id' => Commodity::first()->id
        //        ]);
        $tempbox = factory(OutboundOrderDeliveryTempBox::class)->create();
        $tempitem = factory(OutboundOrderDeliveryTempItem::class)->create();
    }

    public function testBulkPackingMaterials()
    {
        $item = factory(BulkPackingMaterial::class)->create();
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


    public function testInventoryCheck()
    {
        $item = factory(InventoryCheck::class)->create(['items' => [], 'admin_user_id' => 81001]);
    }


    public function testManifest()
    {
        $item = factory(Manifest::class)->create();
    }

    public function testProfitRecord()
    {
        $item = factory(ProfitRecord::class)->create();
    }

    public function testMwsAccount()
    {
        $item = factory(MwsAccount::class)->create();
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

    public function testShopifyToken()
    {
        $item = factory(ShopifyToken::class)->create([
            'user_id' => 81001
        ]);
    }

    public function testSmsCode()
    {
        $item = factory(SmsCode::class)->create();
    }

    public function testStatisticalData()
    {
        $item = factory(StatisticalData::class)->create();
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
}
