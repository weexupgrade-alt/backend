<?php

namespace App\Console\Commands\Ones\Currency;

use App\BulkOutboundOrder;
use App\BulkStorageHistory;
use App\BulkWarehouseEntry;
use App\BulkWarehousesPutCommodityBatch;
use App\BulkWarehousesPutStorageBatch;
use App\BulkWarehouseStorage;
use App\OutboundOrder;
use App\ReturnOrder;
use App\ReturnPlanEntry;
use App\WarehouseEntry;
use App\WarehousesStorageCommodity;

class InitUpdateOrderCurrency extends \Illuminate\Console\Command
{
    protected $signature = 'ones:init-update-order-currency {--warehouseId=9,12} {--currency=CAD}';

    protected $description = '一次性脚本，加币上线之后初始化已完成订单之外订单的币种字段，以及修改储位币种字段';

    public string $logFilePath = '';
    public array $logContent = [];
    public array $successInfo = [];
    public array $successIds = [];
    public array $errorInfo = [];
    public array $errorIds = [];

    public string $currency = 'CAD';

    public function handle(): void
    {
        $this->logFilePath = storage_path() . '/currency_init/update_order_currency';
        $this->successInfo = [];
        $this->successIds = [];
        $this->errorInfo = [];
        $this->errorIds = [];

        $warehouseIdStr = $this->option('warehouseId');
        $warehouseIds = explode(',', $warehouseIdStr);

        $currency = $this->option('currency');
        $this->currency = $currency;

        InitCadCurrencyData::message("-----------------------------\n【提示】开始处理已完成订单之外的订单的币种初始化");
        // 修改订单币种
        $this->updateOrderCurrency($warehouseIds);
    }

    /**
     * 修改订单币种字段
     * @param $warehouseIds
     * @return void
     */
    public function updateOrderCurrency($warehouseIds)
    {
        foreach ($warehouseIds as $warehouseId) {
            InitCadCurrencyData::message('【提示】开始处理 ' . $warehouseId . ' 号仓库，退件订单表：');
            //退件订单表
            $returnOrders = ReturnOrder::query()->where('state', '!=', 'finished')->where('warehouse_id', $warehouseId)->withTrashed()->get();
            InitCadCurrencyData::message('【退件订单】符合条件的退件订单数量为：' . count($returnOrders));

            foreach ($returnOrders as $returnOrder) {
                try {
                    // 备份修改的数据
                    InitCadCurrencyData::backupsOrderData($returnOrder);
                    $returnOrder->currency = $this->currency;
                    $returnOrder->save();
                    $messageMsg = '【退件订单】修改成功，订单ID：' . $returnOrder->id . '；订单状态：' . $returnOrder->state . '；订单币种：' . $returnOrder->currency;
                    InitCadCurrencyData::message($messageMsg);
                    $this->recordInfoSuccess($messageMsg, ReturnOrder::class, $returnOrder->id);
                } catch (\Throwable $e) {
                    $messageMsg = '【严重错误】【退件订单修改币种出错】订单ID：' . $returnOrder->id . '；订单状态：' . $returnOrder->state . '；订单币种：' . $returnOrder->currency . '；错误信息：' . $e->getMessage();
                    InitCadCurrencyData::message($messageMsg, 'error');
                    $this->recordInfoError($messageMsg, ReturnOrder::class, $returnOrder->id);
                }
            }

            //大宗头程表
            $bulkWarehouseEntrys = BulkWarehouseEntry::query()->where('state', '!=', 'on_shelves')->where('warehouse_id', $warehouseId)->withTrashed()->get();
            InitCadCurrencyData::message('【大宗头程单】符合条件的大宗头程单的数量为：' . count($bulkWarehouseEntrys));

            foreach ($bulkWarehouseEntrys as $bulkWarehouseEntry) {
                try {
                    // 备份修改的数据
                    InitCadCurrencyData::backupsOrderData($bulkWarehouseEntry);
                    $bulkWarehouseEntry->currency = $this->currency;
                    $bulkWarehouseEntry->save();
                    $messageMsg = '【大宗头程单】修改成功，订单ID：' . $bulkWarehouseEntry->id . '；订单状态：' . $bulkWarehouseEntry->state . '；订单币种：' . $bulkWarehouseEntry->currency;
                    InitCadCurrencyData::message($messageMsg);
                    $this->recordInfoSuccess($messageMsg, BulkWarehouseEntry::class, $bulkWarehouseEntry->id);
                } catch (\Throwable $e) {
                    $messageMsg = '【严重错误】【大宗头程单修改币种出错】订单ID：' . $bulkWarehouseEntry->id . '；订单状态：' . $bulkWarehouseEntry->state . '；订单币种：' . $bulkWarehouseEntry->currency . '；错误信息：' . $e->getMessage();
                    InitCadCurrencyData::message($messageMsg, 'error');
                    $this->recordInfoError($messageMsg, BulkWarehouseEntry::class, $bulkWarehouseEntry->id);
                }
            }

            //退仓计划表
            $returnPlanEntrys = ReturnPlanEntry::query()->where('state', '!=', 'checked')->where('warehouse_id', $warehouseId)->withTrashed()->get();
            InitCadCurrencyData::message('【退件计划】符合条件的退件计划的数量为：' . count($returnPlanEntrys));

            foreach ($returnPlanEntrys as $returnPlanEntry) {
                try {
                    // 备份修改的数据
                    InitCadCurrencyData::backupsOrderData($returnPlanEntry);
                    $returnPlanEntry->currency = $this->currency;
                    $returnPlanEntry->save();
                    $messageMsg = '【退件计划】修改成功，订单ID：' . $returnPlanEntry->id . '；订单状态：' . $returnPlanEntry->state . '；订单币种：' . $returnPlanEntry->currency;
                    InitCadCurrencyData::message($messageMsg);
                    $this->recordInfoSuccess($messageMsg, ReturnPlanEntry::class, $returnPlanEntry->id);
                } catch (\Throwable $e) {
                    $messageMsg = '【严重错误】【退件计划修改币种出错】订单ID：' . $returnPlanEntry->id . '；订单状态：' . $returnPlanEntry->state . '；订单币种：' . $returnPlanEntry->currency . '；错误信息：' . $e->getMessage();
                    InitCadCurrencyData::message($messageMsg, 'error');
                    $this->recordInfoError($messageMsg, ReturnPlanEntry::class, $returnPlanEntry->id);
                }
            }

            //小包头程表
            $warehouseEntrys = WarehouseEntry::query()->where('state', '!=', 'on_shelves')->where('warehouse_id', $warehouseId)->withTrashed()->get();
            InitCadCurrencyData::message('【小包头程单】符合条件的小包头程单的数量为：' . count($warehouseEntrys));

            foreach ($warehouseEntrys as $warehouseEntry) {
                try {
                    // 备份修改的数据
                    InitCadCurrencyData::backupsOrderData($warehouseEntry);
                    $warehouseEntry->currency = $this->currency;
                    $warehouseEntry->save();
                    $messageMsg = '【小包头程单】修改成功，订单ID：' . $warehouseEntry->id . '；订单状态：' . $warehouseEntry->state . '；订单币种：' . $warehouseEntry->currency;
                    InitCadCurrencyData::message($messageMsg);
                    $this->recordInfoSuccess($messageMsg, WarehouseEntry::class, $warehouseEntry->id);
                } catch (\Throwable $e) {
                    $messageMsg = '【严重错误】【小包头程单修改币种出错】订单ID：' . $warehouseEntry->id . '；订单状态：' . $warehouseEntry->state . '；订单币种：' . $warehouseEntry->currency . '；错误信息：' . $e->getMessage();
                    InitCadCurrencyData::message($messageMsg, 'error');
                    $this->recordInfoError($messageMsg, WarehouseEntry::class, $warehouseEntry->id);
                }
            }

            //大宗出库单
            $bulkOutboundOrders = BulkOutboundOrder::query()->where('state', '!=', 'finished')->where('warehouse_id', $warehouseId)->withTrashed()->get();
            InitCadCurrencyData::message('【大宗出库单】符合条件的大宗出库单的数量为：' . count($bulkOutboundOrders));

            foreach ($bulkOutboundOrders as $bulkOutboundOrder) {
                try {
                    // 备份修改的数据
                    InitCadCurrencyData::backupsOrderData($bulkOutboundOrder);
                    $bulkOutboundOrder->currency = $this->currency;
                    $bulkOutboundOrder->save();
                    $messageMsg = '【大宗出库单】修改成功，订单ID：' . $bulkOutboundOrder->id . '；订单状态：' . $bulkOutboundOrder->state . '；订单币种：' . $bulkOutboundOrder->currency;
                    InitCadCurrencyData::message($messageMsg);
                    $this->recordInfoSuccess($messageMsg, BulkOutboundOrder::class, $bulkOutboundOrder->id);
                } catch (\Throwable $e) {
                    $messageMsg = '【严重错误】【大宗出库单修改币种出错】订单ID：' . $bulkOutboundOrder->id . '；订单状态：' . $bulkOutboundOrder->state . '；订单币种：' . $bulkOutboundOrder->currency . '；错误信息：' . $e->getMessage();
                    InitCadCurrencyData::message($messageMsg, 'error');
                    $this->recordInfoError($messageMsg, BulkOutboundOrder::class, $bulkOutboundOrder->id);
                }
            }

            //小包出库单
            $outbounds = OutboundOrder::query()->where('state', '!=', 'finished')->withTrashed()->where('warehouse_id', $warehouseId)->get();
            InitCadCurrencyData::message('【小包出库单】符合条件的小包出库单的数量为：' . count($outbounds));

            foreach ($outbounds as $outbound) {
                try {
                    // 备份修改的数据
                    InitCadCurrencyData::backupsOrderData($outbound);
                    $outbound->currency = $this->currency;
                    $outbound->save();
                    $messageMsg = '【小包出库单】修改成功，订单ID：' . $outbound->id . '；订单状态：' . $outbound->state . '；订单币种：' . $outbound->currency;
                    InitCadCurrencyData::message($messageMsg);
                    $this->recordInfoSuccess($messageMsg, OutboundOrder::class, $outbound->id);
                } catch (\Throwable $e) {
                    $messageMsg = '【严重错误】【小包出库单修改币种出错】订单ID：' . $outbound->id . '；订单状态：' . $outbound->state . '；订单币种：' . $outbound->currency . '；错误信息：' . $e->getMessage();
                    InitCadCurrencyData::message($messageMsg, 'error');
                    $this->recordInfoError($messageMsg, OutboundOrder::class, $outbound->id);
                }
            }

            // 大宗商品批次表
            $bulkWarehousePutStorageBatchIds = BulkWarehousesPutStorageBatch::query()->where('warehouse_id', $warehouseId)->withTrashed()->pluck('id')->toArray();
            $bulkWarehousePutCommodityBatch = BulkWarehousesPutCommodityBatch::query()->whereIn('parent_batch_id', $bulkWarehousePutStorageBatchIds)->withTrashed()->get();
            InitCadCurrencyData::message('【大宗商品批次】符合条件的大宗商品批次的数量为：' . count($bulkWarehousePutCommodityBatch));

            foreach ($bulkWarehousePutCommodityBatch as $batch) {
                try {
                    // 备份修改的数据
                    InitCadCurrencyData::backupsOrderData($batch);
                    $batch->currency = $this->currency;
                    $batch->save();
                    $messageMsg = '【大宗商品批次】修改成功，订单ID：' . $batch->id . '；；订单币种：' . $batch->currency;
                    InitCadCurrencyData::message($messageMsg);
                    $this->recordInfoSuccess($messageMsg, BulkWarehousesPutCommodityBatch::class, $batch->id);
                } catch (\Throwable $e) {
                    $messageMsg = '【严重错误】【大宗商品批次修改币种出错】订单ID：' . $batch->id . '；订单币种：' . $batch->currency . '；错误信息：' . $e->getMessage();
                    InitCadCurrencyData::message($messageMsg, 'error');
                    $this->recordInfoError($messageMsg, BulkWarehousesPutCommodityBatch::class, $batch->id);
                }
            }

            // 大宗储位
            $bulkWarehouseStorageIds = BulkWarehouseStorage::query()->where('warehouse_id', $warehouseId)->pluck('id')->toArray();
            $bulkStorageHistory = BulkStorageHistory::query()->whereIn('container_id', $bulkWarehouseStorageIds)->get();
            InitCadCurrencyData::message('【大宗储位】符合条件的大宗储位的数量为：' . count($bulkWarehousePutCommodityBatch));
            foreach ($bulkStorageHistory as $history) {
                try {
                    // 备份修改的数据
                    InitCadCurrencyData::backupsOrderData($history);
                    $history->currency = $this->currency;
                    $history->save();
                    $messageMsg = '【大宗储位】修改成功，订单ID：' . $history->id . '；；订单币种：' . $history->currency;
                    InitCadCurrencyData::message($messageMsg);
                    $this->recordInfoSuccess($messageMsg, BulkStorageHistory::class, $history->id);
                } catch (\Throwable $e) {
                    $messageMsg = '【严重错误】【大宗储位修改币种出错】订单ID：' . $history->id . '；订单币种：' . $history->currency . '；错误信息：' . $e->getMessage();
                    InitCadCurrencyData::message($messageMsg, 'error');
                    $this->recordInfoError($messageMsg, BulkStorageHistory::class, $history->id);
                }
            }

            // 小包储位
            $warehouseStorageCommodity = WarehousesStorageCommodity::query()->where('warehouse_id', $warehouseId)->withTrashed()->get();
            InitCadCurrencyData::message('【小包储位】符合条件的小包储位的数量为：' . count($bulkWarehousePutCommodityBatch));
            foreach ($warehouseStorageCommodity as $item) {
                try {
                    // 备份修改的数据
                    InitCadCurrencyData::backupsOrderData($item);
                    $item->currency = $this->currency;
                    $item->save();
                    $messageMsg = '【小包储位】修改成功，订单ID：' . $item->id . '；；订单币种：' . $item->currency;
                    InitCadCurrencyData::message($messageMsg);
                    $this->recordInfoSuccess($messageMsg, WarehousesStorageCommodity::class, $item->id);
                } catch (\Throwable $e) {
                    $messageMsg = '【严重错误】【小包储位修改币种出错】订单ID：' . $item->id . '；订单币种：' . $item->currency . '；错误信息：' . $e->getMessage();
                    InitCadCurrencyData::message($messageMsg, 'error');
                    $this->recordInfoError($messageMsg, WarehousesStorageCommodity::class, $item->id);
                }
            }
        }
    }

    /**
     * 保存刷新日志数据
     * @return void
     */
    public function saveRefreshLogData(): void
    {
        InitCadCurrencyData::recordIdsInfo(
            $this->logFilePath,
            ['info' => $this->successInfo, 'ids' => $this->successIds]
        );

        InitCadCurrencyData::recordIdsInfo(
            $this->logFilePath,
            ['info' => $this->errorInfo, 'ids' => $this->errorIds],
            'error'
        );
    }

    public function recordInfoSuccess($message, $type, $orderId)
    {
        $this->successInfo[] = $message;
        $this->successIds[] = [
            'type' => $type,
            'id' => $orderId,
        ];
        // 每次记录之后都进行覆写，以免错误中断
        $this->saveRefreshLogData();
    }

    public function recordInfoError($message, $type, $orderId)
    {
        $this->errorInfo[] = $message;
        $this->errorIds[] = [
            'type' => $type,
            'id' => $orderId,
        ];
        // 每次记录之后都进行覆写，以免错误中断
        $this->saveRefreshLogData();
    }
}
