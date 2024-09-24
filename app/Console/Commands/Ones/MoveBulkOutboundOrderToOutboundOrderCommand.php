<?php

namespace App\Console\Commands\Ones;

use Godruoyi\Snowflake\LaravelSequenceResolver;
use Godruoyi\Snowflake\Snowflake;
use Illuminate\Console\Command;
use App\BulkOutboundOrder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use App\OutboundOrder;

class MoveBulkOutboundOrderToOutboundOrderCommand extends Command
{
    protected $signature = 'move:bulk-outbound-order-to-outbound-order';

    protected $description = '把 bulk_outbound_orders 表里面的数据，都转移到 outbound_orders 表里面';

    private function infoAndLog($message)
    {
        $this->line($message);
        \App\Helper::writeLog('bulk-outbound-order-to-outbound-order', $message);
    }

    public function handle(): void
    {
        $this->infoAndLog('开始迁移数据...');

        // 1. 按照 cursor 的方式依次读取 bulk_outbound_orders 表里面的数据
        // 2. 依次插入到 outbound_orders 表里面
        // 3. 如果 bulk_outbound_orders 的 id 在 10000000 一下，则是自增id，需要修改为雪花 id
        // 3.1 如果修改为了雪花id, 那么需要把所有关联的表里面的 bulk_outbound_order_id 都修改为新的雪花id， 涉
        // 及这些表和字段：
        // - bulk_outbound_order_deliveries.order_id
        // - charge_details.chargeable_id and chargeable_type = 'App\BulkOutboundOrder'
        // - state_machine_logs.logable_id and logable_type = 'App\BulkOutboundOrder'
        // - v2_warehouse_inventory_log_histories.order_id
        // - v2_warehouse_entry_boxes.order_id and data_type = 'bulk_commodity'
        // - user_bills.order_id

        $snowflake = new Snowflake(config('snowflake.datacenter_id'), config('snowflake.worker_id'));
        $snowflake->setSequenceResolver(new LaravelSequenceResolver(Cache::store('redis')));

        DB::table('bulk_outbound_orders')->orderBy('id')->cursor()->each(function ($bulkOrder) use ($snowflake) {
            \DB::transaction(function () use ($snowflake, $bulkOrder) {
                $this->infoAndLog('开始处理订单：' . $bulkOrder->id);
                // 1. 读取 bulk_outbound_orders 表里面的数据
                // 2. 插入到 outbound_orders 表里面
                $data = (array)$bulkOrder;

                // 3. 检查是否需要修改为雪花 id
                if ($bulkOrder->id < 10000000) {
                    $originalId = $bulkOrder->id;

                    $newId = $snowflake->id();

                    $data['id'] = $newId;

                    $this->infoAndLog('订单：' . $originalId . ' 需要修改为雪花 id：' . $newId);


                    // 保存 originId merge 到 meta 字段
                    $data['meta'] = $data['meta'] ?
                        json_encode(array_merge(json_decode($data['meta'], true), ['originId' => $originalId])) : json_encode(['originId' => $originalId]);

                    // 3.1 更新关联表的 id
                    $this->updateRelatedTables($bulkOrder->id, $newId);
                }
                DB::table('outbound_orders')->insert($data);
            });
        });

        $this->infoAndLog('迁移数据完成！');
    }


    private function updateRelatedTables($oldId, $newId)
    {
        // 更新 bulk_outbound_order_deliveries
        $deliveries = DB::table('bulk_outbound_order_deliveries')
            ->where('order_id', $oldId)
            ->get();
        foreach ($deliveries as $delivery) {
            $this->infoAndLog('更新 bulk_outbound_order_deliveries 表，id 为 ' . $delivery->id . ' 记录，将 order_id 从 ' . $delivery->order_id . ' 更新为 ' . $newId);
            DB::table('bulk_outbound_order_deliveries')
                ->where('id', $delivery->id)
                ->update(['order_id' => $newId]);
        }

        // 更新 charge_details
        $chargeDetails = DB::table('charge_details')
            ->where('chargeable_id', $oldId)
            ->where('chargeable_type', 'App\BulkOutboundOrder')
            ->get();
        foreach ($chargeDetails as $chargeDetail) {
            $this->infoAndLog('更新 charge_details 表，id 为 ' . $chargeDetail->id . ' 的记录，将 chargeable_id 从' . $chargeDetail->chargeable_id . ' 更新为 ' . $newId);
            DB::table('charge_details')
                ->where('id', $chargeDetail->id)
                ->update(['chargeable_id' => $newId]);
        }

        // 更新 state_machine_logs
        $stateMachineLogs = DB::table('state_machine_logs')
            ->where('logable_id', $oldId)
            ->where('logable_type', 'App\BulkOutboundOrder')
            ->get();
        foreach ($stateMachineLogs as $log) {
            $this->infoAndLog('更新 state_machine_logs 表，id 为 ' . $log->id . ' 的记录，将 logable_id 从 ' . $log->logable_id . ' 更新为 ' . $newId);
            DB::table('state_machine_logs')
                ->where('id', $log->id)
                ->update(['logable_id' => $newId]);
        }

        // 更新 v2_warehouse_inventory_log_histories
        $inventoryLogs = DB::table('v2_warehouse_inventory_log_histories')
            ->where('order_id', $oldId)
            ->where('data_type', 'bulk_commodity')
            ->get();
        foreach ($inventoryLogs as $log) {
            $this->infoAndLog('更新 v2_warehouse_inventory_log_histories 表，id 为 ' . $log->id . ' 的记录，将 order_id 从 ' . $log->order_id . ' 更新为 ' . $newId);
            DB::table('v2_warehouse_inventory_log_histories')
                ->where('id', $log->id)
                ->update(['order_id' => $newId]);
        }

        // 更新 v2_warehouse_entry_boxes
        $entryBoxes = DB::table('v2_warehouse_entry_boxes')
            ->where('order_id', $oldId)
            ->where('data_type', 'bulk_commodity')
            ->get();
        foreach ($entryBoxes as $entryBox) {
            $this->infoAndLog('更新 v2_warehouse_entry_boxes 表，id 为 ' . $entryBox->id . ' 的记录，将 order_id 从 ' . $entryBox->order_id . ' 更新为 ' . $newId);
            DB::table('v2_warehouse_entry_boxes')
                ->where('id', $entryBox->id)
                ->update(['order_id' => $newId]);
        }

        // 更新 user_bills
        $userBills = DB::table('user_bills')
            ->where('order_id', $oldId)
            ->get();
        foreach ($userBills as $userBill) {
            $this->infoAndLog('更新 user_bills 表，id 为 ' . $userBill->id . ' 的记录，将 order_id 从 ' . $userBill->order_id . ' 更新为 ' . $newId);
            DB::table('user_bills')
                ->where('id', $userBill->id)
                ->update(['order_id' => $newId]);
        }
    }
}
