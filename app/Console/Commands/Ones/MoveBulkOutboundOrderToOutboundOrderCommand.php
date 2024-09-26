<?php

namespace App\Console\Commands\Ones;

use App\Helper;
use Godruoyi\Snowflake\LaravelSequenceResolver;
use Godruoyi\Snowflake\Snowflake;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class MoveBulkOutboundOrderToOutboundOrderCommand extends Command
{
    protected $signature = 'move:bulk-outbound-order-to-outbound-order';

    protected $description = '把 bulk_outbound_orders 表里面的数据，都转移到 outbound_orders 表里面';

    private function infoAndLog($message)
    {
        $this->line($message);
        Helper::writeLog('bulk-outbound-order-to-outbound-order', $message);
    }

    /**
     * 第一步： 把不是雪花 id 的 bulk_outbound_orders 表里面的数据，及其关联数据， 都修改为雪花 id
     * @return void
     */
    public function toSnowflakeId()
    {
        $snowflake = new Snowflake(config('snowflake.datacenter_id'), config('snowflake.worker_id'));
        $snowflake->setSequenceResolver(new LaravelSequenceResolver(Cache::store('redis')));

        DB::table('bulk_outbound_orders')->where([
            ['id', '<=', 10000000],
        ])->orderByDesc(column: 'id')->chunkById(1000, callback: function ($bulkOrders) use ($snowflake) {
            \DB::transaction(function () use ($snowflake, $bulkOrders) {
                $idMap = [];
                foreach ($bulkOrders as $bulkOrder) {
                    $originId = $bulkOrder->id;
                    $idMap[$originId] = $snowflake->id();
                    $meta = $bulkOrder->meta ?
                        json_encode(array_merge(json_decode($bulkOrder->meta, true), ['originId' =>
                        $originId])) : json_encode(value: ['originId' => $originId]);

                    DB::table('bulk_outbound_orders')
                        ->where('id', $originId)
                        ->update([
                            'id' => $idMap[$originId],
                            'meta' => $meta
                        ]);
                }

                Helper::writeLog('bulk-outbound-order-to-outbound-order', 'idMap: ' . json_encode($idMap));

                // 更新关联表的 id
                $this->updateRelatedTables($idMap);
            });

        });


    }

    public function handle(): void
    {
        $this->infoAndLog('开始迁移数据...');

        $this->infoAndLog("开始修改自增id为雪花id...");

        $this->toSnowflakeId();

        $this->infoAndLog("修改自增id为雪花id完成！");

        // 1. 按照 cursor 的方式依次读取 bulk_outbound_orders 表里面的数据
        // 2. 依次插入到 outbound_orders 表里面
        // 3. 如果 bulk_outbound_orders 的 id 在 10000000 一下，则是自增id，需要修改为雪花 id
        $sum = 0;
        DB::table('bulk_outbound_orders')->orderByDesc(column: 'id')->chunkById(1000, function ($bulkOrders) use (&$sum) {
            try {
                \DB::transaction(function () use ($sum, $bulkOrders) {
                    $this->infoAndLog('开始新一批订单：' . ($sum + count($bulkOrders)));
                    $data[] = [];
                    foreach ($bulkOrders as $bulkOrder) {
                        // 1. 读取 bulk_outbound_orders 表里面的数据
                        // 2. 插入到 outbound_orders 表里面
                        $data[] = (array)$bulkOrder;
                    }
                    DB::table('outbound_orders')->insert($data);
                });
            } catch (\Throwable $e) {
                $this->infoAndLog('写入大宗订单到 outbound_orders 出现异常：' . $e->getMessage());
            }
        });

        $this->infoAndLog('迁移数据完成！');
    }


    // 3.1 如果修改为了雪花id, 那么需要把所有关联的表里面的 bulk_outbound_order_id 都修改为新的雪花id， 涉
    // 及这些表和字段：
    // - bulk_outbound_order_deliveries.order_id
    // - charge_details.chargeable_id and chargeable_type = 'App\BulkOutboundOrder'
    // - state_machine_logs.logable_id and logable_type = 'App\BulkOutboundOrder'
    // - v2_warehouse_inventory_log_histories.order_id
    // - v2_warehouse_entry_boxes.order_id and data_type = 'bulk_commodity'
    // - user_bills.order_id
    private function updateRelatedTables($idMap)
    {
        // 更新 bulk_outbound_order_deliveries
        $cases = [];
        $oldIds = [];

        foreach ($idMap as $oldId => $newId) {
            $cases[] = "WHEN $oldId THEN $newId";
            $oldIds[] = $oldId;
        }
        $casesString = implode(' ', $cases);

        $affectedRows = DB::table('bulk_outbound_order_deliveries')
            ->whereIn('order_id', $oldIds)
            ->update([
                'order_id' => DB::raw("CASE order_id $casesString END")
            ]);
        $this->infoAndLog("批量更新 bulk_outbound_order_deliveries 表，共更新 {$affectedRows} 条记录");

        // 更新 charge_details
        $affectedRows = DB::table('charge_details')
            ->whereIn('chargeable_id', $oldIds)
            ->where('chargeable_type', 'App\BulkOutboundOrder')
            ->update([
                'chargeable_id' => DB::raw("CASE chargeable_id $casesString END")
            ]);
        $this->infoAndLog("批量更新 charge_details 表，共更新 {$affectedRows} 条记录");

        // 更新 state_machine_logs
        $affectedRows = DB::table('state_machine_logs')
            ->whereIn('logable_id', $oldIds)
            ->where('logable_type', 'App\BulkOutboundOrder')
            ->update([
                'logable_id' => DB::raw("CASE logable_id $casesString END")
            ]);
        $this->infoAndLog("批量更新 state_machine_logs 表，共更新 {$affectedRows} 条记录");

        // 更新 v2_warehouse_inventory_log_histories
        $affectedRows = DB::table('v2_warehouse_inventory_log_histories')
            ->whereIn('order_id', $oldIds)
            ->where('data_type', 'bulk_commodity')
            ->update([
                'order_id' => DB::raw("CASE order_id $casesString END")
            ]);
        $this->infoAndLog("批量更新 v2_warehouse_inventory_log_histories 表，共更新 {$affectedRows} 条记录");

        // 更新 v2_warehouse_entry_boxes
        $affectedRows = DB::table('v2_warehouse_entry_boxes')
            ->whereIn('order_id', $oldIds)
            ->where('data_type', 'bulk_commodity')
            ->update([
                'order_id' => DB::raw("CASE order_id $casesString END")
            ]);
        $this->infoAndLog("批量更新 v2_warehouse_entry_boxes 表，共更新 {$affectedRows} 条记录");

        // 更新 user_bills
        $affectedRows = DB::table('user_bills')
            ->whereIn('order_id', $oldIds)
            ->where('remark', 'like', '%大宗订单%')
            ->update([
                'order_id' => DB::raw("CASE order_id $casesString END")
            ]);
        $this->infoAndLog("批量更新 user_bills 表，共更新 {$affectedRows} 条记录");
    }
}
