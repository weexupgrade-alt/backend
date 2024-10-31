<?php

namespace App\Traits;

use App\BulkOutboundOrder;
use App\BulkStorageBoxItem;
use App\BulkStorageHistory;
use App\BulkWarehouseEntry;
use App\BulkWarehousesPutCommodityBatch;
use App\BulkWarehousesPutStorageBatch;
use App\BulkWarehouseStorage;
use App\DirectOrder;
use App\Exceptions\LogicException;
use App\Helper;
use App\Models\Temu\TemuQueryOrder;
use App\Models\TruckDeliveryOrder;
use App\Models\TruckInboundOrder;
use App\Models\TruckOutboundOrder;
use App\OutboundOrder;
use App\ReturnOrder;
use App\ReturnPlanEntry;
use App\ReturnPlanEntryBox;
use App\StorageHistory;
use App\Warehouse;
use App\WarehouseEntry;
use App\WarehousesPutCommodityBatch;
use App\WarehousesPutStorageBatch;
use App\WarehousesStorage;
use App\WarehousesStorageCommodity;

trait CurrencyStorage
{
    public static function getCurrencyForCondition($model)
    {
        $currency = null;
        switch (get_class($model)) {
            case WarehouseEntry::class:       // 小包头程入库单
            case BulkWarehouseEntry::class:   // 大宗头程入库单
            case ReturnOrder::class:          // 退件单
            case ReturnPlanEntry::class:      // 退件计划
            case BulkOutboundOrder::class:    // 大宗出库单
            case OutboundOrder::class:        // 小包出库单
            case TemuQueryOrder::class:       // 临时模拟订单
            case DirectOrder::class:          // 虚拟仓出库单
            case WarehousesStorageCommodity::class:  // 小宗储位
            case BulkStorageBoxItem::class:   // 大宗储位
                $currency = Warehouse::getCurrencyForWarehouseId($model->warehouse_id);
                break;
            case ReturnPlanEntryBox::class:
                $currency = Warehouse::getCurrencyForWarehouseId($model->entry->warehouse_id);
                break;
            case BulkStorageHistory::class:   // 大宗储位
                $storage = BulkWarehouseStorage::query()->findOrFail($model->container_id);
                $currency = Warehouse::getCurrencyForWarehouseId($storage->warehouse_id);
                break;
            case StorageHistory::class: // 小包储位历史记录
                $storage = WarehousesStorage::query()->findOrFail($model->container_id);
                $currency = Warehouse::getCurrencyForWarehouseId($storage->warehouse_id);
                break;
            case TruckDeliveryOrder::class:  // 卡车相关
            case TruckInboundOrder::class:
            case TruckOutboundOrder::class:
                $currency = Warehouse::CURRENCY_USD;
                break;
            case BulkWarehousesPutCommodityBatch::class:  // 大宗的批次储位
                // 拿取批次
                $storageBatch = BulkWarehousesPutStorageBatch::query()->findOrFail($model->parent_batch_id);
                $currency = Warehouse::getCurrencyForWarehouseId($storageBatch->warehouse_id);
                break;
            case WarehousesPutCommodityBatch::class: // 小包批次储位记录
                // 拿取批次
                $storageBatch = WarehousesPutStorageBatch::query()->findOrFail($model->parent_batch_id);
                $currency = Warehouse::getCurrencyForWarehouseId($storageBatch->warehouse_id);
                break;
        }
        Helper::writeLog('currency-model-create-log', 'model class name :' . get_class($model) . '； currency: ' . $currency . '；model data：' .
            json_encode($model->getAttributes()));
        // 必须查找到，查找不到直接报错
        if (empty($currency)) {
            throw new LogicException('没有找到对应的货币单位');
        }
        return $currency;
    }

    public static function currencyBoot()
    {
        self::creating(function ($model) {
            // 获取币种参数
            $model->currency = self::getCurrencyForCondition($model);
        });
        self::updating(function ($model) {
            if ($model->getOriginal('warehouse_id') != $model->warehouse_id) {
                // 获取币种参数
                 $model->currency = self::getCurrencyForCondition($model);
            }
        });
    }
}
