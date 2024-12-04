<?php

namespace Tests\Unit\Models;

use App\AdminRole;
use App\AdminRolePermission;
use App\AdminUserPermission;
use App\CommodityDiscardRecord;
use App\Manifest;
use App\Models\TruckDeliveryOrder;
use App\Models\TruckInboundOrder;
use App\Models\TruckOutboundOrder;
use App\Models\TruckQueryOrder;
use App\Models\WarehouseShippingChannel;
use App\Models\WarehouseStoragePutawayHoldLog;
use App\Models\WarehouseStorageTaskLog;
use App\Models\WarehouseStorageTransferLogs;
use App\PackingMaterial;
use App\Setting;
use App\StateMachineLog;
use App\SupportTicket;
use App\UserArrearageNotice;
use App\UserEmployee;
use App\UserEmployeeRole;
use App\Warehouse;
use App\WarehouseStocktakeRecommendStorageLog;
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
