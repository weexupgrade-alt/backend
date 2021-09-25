<?php

namespace App\Console\Commands\Fixtures;

use App\BulkCommodity;
use App\BulkOutboundOrder;
use App\BulkWarehouseEntry;
use App\BulkWarehouseStorage;
use App\Helper;
use App\InventoryLog;
use App\ModelLog;
use Illuminate\Console\Command;

class ProcessBulkStorageRecord extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'process:bulk-storage-record';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = '处理大宗出入库日志历史数据';

    /**
     * Create a new command instance.
     *
     * @return void
     */
    public function __construct()
    {
        parent::__construct();
    }

    /**
     * Execute the console command.
     *
     * @return mixed
     */
    public function handle()
    {

       set_time_limit(0);

       $records =  ModelLog::where('order_id', '>', 0)->orderBy('id', 'desc')->limit(30000)->get();
       echo 'start:'  . date('H:i:s');
       foreach ($records AS $record) {
           /*
            $meta = $record->meta;

            if (isset($meta['container_id'])) {
                $container = BulkWarehouseStorage::where('container_id', $meta['container_id'])
                ->where('warehouse_id', $record->warehouse_id)->first();
                if ($container) {
                    $record->container_id = $container->id ?? 0;
                    $record->container = $meta['container_id'];
                }else {
                    Helper::WriteLog('process_bulk_storage_record', "[record] " . $record->id . " [container]  " . $meta['container_id'] . " not found");
                }
            }

            if(isset($meta['after_count']) && isset($meta['before_count'])) {
                $record->add_quantity = 0;
                $record->deduce_quantity = 0;

                if ($meta['after_count'] > $meta['before_count']) {
                    $record->add_quantity = $meta['after_count'] - $meta['before_count'];
                    $record->change_method = InventoryLog::CHANGE_METHOD_TO_BULK_COMMODITY;

                }else {
                    $record->deduce_quantity = $meta['before_count'] - $meta['after_count'];
                    $record->change_method = InventoryLog::CHANGE_METHOD_TO_COMMON_COMMODITY;

                }

                $record->before_quantity = $meta['before_count'];
                $record->after_quantity = $meta['after_count'];
            }

            if (isset($meta['commodity_id'])) {
                $commodity = BulkCommodity::find($meta['commodity_id']);
                if ($commodity) {
                    $record->commodity_id = $meta['commodity_id'];
                    $record->commodity_name = $commodity->declareChineseName ?? '';
                    $record->commodity_barcode = $commodity->barCode ?? '';
                    $record->user_id = $commodity->user_id ?? 0;
                }else {
                    Helper::WriteLog('process_bulk_storage_record', "[record] " . $record->id . " [commodity] " . $meta['commodity_id'] . " not found");
                }
            }

            if (isset($meta['entryId'])) {
                $entry = BulkWarehouseEntry::where('entryId', $meta['entryId'])->where('warehouse_id', $record->warehouse_id)->first();
                if ($entry) {
                    $record->entry_id = $entry->id;
                    $record->entry_no = $meta['entryId'];
                    $record->change_method = InventoryLog::CHANGE_METHOD_BULK_WARE_HOUSE_ENTRY;
                }else {
                    Helper::WriteLog('process_bulk_storage_record', "[record] " . $record->id . " [BulkWarehouseEntry] " . $meta['entryId'] . " not found");
                }
            }

            if (isset($meta['order_id'])) {
                $order = BulkOutboundOrder::where('orderId', $meta['order_id'])->where('warehouse_id', $record->warehouse_id)->first();
                if ($order) {
                    $record->order_id = $order->id;
                    $record->order_no = $meta['order_id'];
                    $record->change_method =  $order->type;
                }else {
                    Helper::WriteLog('process_bulk_storage_record', "[record] " . $record->id . " [BulkOutboundOrder] " . $meta['order_id'] . " not found");
                }
            }

            if (isset($meta['user_id'])) {
                $record->user_id = $meta['user_id'];
            }


            if (isset($meta['change-type']) && $meta['change-type'] == 'put-away') {
                $record->change_method = InventoryLog::CHANGE_METHOD_RETURN_PLAN_ENTRY;
            }

            if (isset($meta['change-type']) && $meta['change-type'] == 'delete-plan') {
                $record->change_method = InventoryLog::CHANGE_METHOD_RETURN_PLAN_DELETE;
            }

            if (isset($meta['change-type']) && $meta['change-type'] == 'discard') {
                $record->change_method = InventoryLog::CHANGE_METHOD_BULK_COMMODITY_DISCARD;
            }

            if (isset($meta['change-type']) && $meta['change-type'] == 'outbound') {
                $record->change_method = InventoryLog::CHANGE_METHOD_BULK_OUTBOUND_ORDER;
            }

            if (isset($meta['action']) && $meta['action'] == 'error-change-bar-code') {
                $record->change_method = InventoryLog::CHANGE_METHOD_RETURN_PLAN_ERROR;
            }
             */


            //更新大宗出库单日志，补充字段order_type信息
            Helper::WriteLog('process_bulk_storage_record', "[record] " . $record->id . " [change_method] " .  $record->change_method);
            $record->order_type = $record->change_method;
            $record->change_method = InventoryLog::CHANGE_METHOD_BULK_OUTBOUND_ORDER;
            $record->save();
        }

        echo 'end:'  . date('H:i:s');
    }
}
