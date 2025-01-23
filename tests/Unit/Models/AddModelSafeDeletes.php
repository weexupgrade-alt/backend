<?php

namespace Tests\Unit\Models;

use App\AdminRole;
use App\AdminRolePermission;
use App\AdminUserPermission;
use App\ChargeOrder;
use App\CommodityDiscardRecord;
use App\DataScopePermission;
use App\InboundOrderBox;
use App\InboundOrderBoxItem;
use App\InboundOrderStocktakeItem;
use App\InventoryLog;
use App\Manifest;
use App\Models\OutboundOrderDeliveryItemNewBarcode;
use App\Models\Robot;
use App\Models\RobotEventLog;
use App\Models\RobotTote;
use App\Models\RobotToteBin;
use App\Models\RobotToteType;
use App\Models\TruckDeliveryOrder;
use App\Models\TruckInboundOrder;
use App\Models\TruckOutboundOrder;
use App\Models\TruckQueryOrder;
use App\Models\WarehouseShippingChannel;
use App\Models\WarehouseStoragePutawayHoldLog;
use App\Models\WarehouseStorageTaskLog;
use App\Models\WarehouseStorageTransferLogs;
use App\OrderAddress;
use App\OrderItem;
use App\OutboundOrderDelivery;
use App\OutboundOrderDeliveryBox;
use App\OutboundOrderDeliveryBoxItem;
use App\OutboundOrderDeliveryItem;
use App\OutboundOrderDeliveryTempBox;
use App\OutboundOrderDeliveryTempItem;
use App\PackingMaterial;
use App\ReturnPlanEntryBox;
use App\ReturnPlanEntryBoxItem;
use App\Setting;
use App\StateMachineLog;
use App\SupportTicket;
use App\User;
use App\UserArrearageNotice;
use App\UserEmployee;
use App\UserEmployeeRole;
use App\Warehouse;
use App\WarehouseInventoryLog;
use App\WarehouseStocktakeRecommendStorageLog;
use App\WarehouseStorage;
use App\WarehouseStorageHistory;
use Tests\Unit\UnitTestCase;

class AddModelSafeDeletes extends UnitTestCase
{
    public function testAddModelSafeDeletesList()
    {
        $modelList = [
            AdminRolePermission::class,
            AdminRole::class,
            AdminUserPermission::class,
            CommodityDiscardRecord::class,
            Manifest::class,
            PackingMaterial::class,
            WarehouseStocktakeRecommendStorageLog::class,
            Setting::class,
            StateMachineLog::class,
            SupportTicket::class,
            TruckDeliveryOrder::class,
            TruckInboundOrder::class,
            TruckOutboundOrder::class,
            TruckQueryOrder::class,
            UserArrearageNotice::class,
            UserEmployeeRole::class,
            UserEmployee::class,
            Warehouse::class,
            WarehouseShippingChannel::class,
            WarehouseStoragePutawayHoldLog::class,
            WarehouseStorageTaskLog::class,
            WarehouseStorageTransferLogs::class,

            ChargeOrder::class,
            OutboundOrderDelivery::class,
            OutboundOrderDeliveryBoxItem::class,
            OutboundOrderDeliveryBox::class,
            OutboundOrderDeliveryItemNewBarcode::class,
            OutboundOrderDeliveryItem::class,
            OutboundOrderDeliveryTempBox::class,
            OutboundOrderDeliveryTempItem::class,
            OrderAddress::class,
            OrderItem::class,
            ReturnPlanEntryBoxItem::class,
            ReturnPlanEntryBox::class,
            RobotEventLog::class,
            RobotToteBin::class,
            RobotToteType::class,
            RobotTote::class,
            Robot::class,
            User::class,
            WarehouseStorageHistory::class,
            InboundOrderBoxItem::class,
            InboundOrderBox::class,
            WarehouseInventoryLog::class,
            WarehouseStorage::class,
            InboundOrderStocktakeItem::class,
            DataScopePermission::class,
        ];
        foreach ($modelList as $modelName) {
            $model = factory($modelName)->create();
            $id = $model->id;

            $model->delete();

            $model = $modelName::query()->find($id);

            $this->assertEmpty($model);

            // 查询出来已删除的数据
            $model = $modelName::query()->where('id', $id)->withTrashed()->first();
            $this->assertNotEmpty($model);
            $this->assertNotNull($model->deleted_at);
        }
    }
}
