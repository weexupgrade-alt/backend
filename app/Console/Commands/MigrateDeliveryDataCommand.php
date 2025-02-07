<?php

namespace App\Console\Commands;

use App\BulkOutboundOrder;
use App\Helper;
use Illuminate\Support\Facades\Cache;
use Godruoyi\Snowflake\LaravelSequenceResolver;
use Godruoyi\Snowflake\Snowflake;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class MigrateDeliveryDataCommand extends Command
{
    private function infoAndLog($message)
    {
        $this->line($message);
        \App\Helper::writeLog('migrate_delivery_data', $message);
    }


    protected $signature = 'migrate:delivery-data {--batch-size=1000}';
    protected $description = '将 delivery 相关表的数据迁移到 orders 相关表中';


    // 获得多条 delivery 的订单ID
    public function getMultiDeliveryOrders()
    {
        $orderIds = DB::table('outbound_order_deliveries')
            ->select('order_id')
            ->whereNull('deleted_at')
            ->groupBy('order_id')
            ->havingRaw('count(order_id) > 1')
            ->orderByRaw('count(order_id) desc')
            ->pluck('order_id')
            ->toArray();
        $this->infoAndLog('获得多条 delivery 的订单ID: ' . implode(',', $orderIds));
        return $orderIds;
    }

    public function handle()
    {
        $this->info('开始迁移 delivery 数据...');

        // 获取多条 delivery 的订单ID
        $multiDeliveryOrderIds = $this->getMultiDeliveryOrders();

        // 处理多条 delivery 的订单
        $this->migrateMultiDeliveryData($multiDeliveryOrderIds);

        // 处理单条 delivery 的订单
        $this->migrateDeliveryData(multiDeliveryOrderIds: $multiDeliveryOrderIds);

        $this->info('迁移 delivery 数据完成！');

//         更新 delivery_items 的 snowflake_id
        $this->info('开始更新 delivery_items 的 snowflake_id ...');
        $this->updateDeliveryItemsSnowflakeId();

        $this->info('更新 delivery_items 的 snowflake_id 完成！');

        $this->info('迁移 delivery_items 数据到 outbound_items 表');
        $this->migrateDeliveryItemsToOutboundItems();

        $this->info('迁移 delivery_items 数据到 outbound_items 表完成！');

        $this->info("开始更新 order_addresses 表的 orderable_id 和 orderable_type 字段");
        $this->updateOrderAddress();
        $this->info("更新 order_addresses 表的 orderable_id 和 orderable_type 字段完成！");

        $this->info("开始更新 outbound_order_boxes 表的 order_id 字段");
        $this->updateDeliveryBox();
        $this->info("更新 outbound_order_boxes 表的 order_id 字段完成！");
    }

    public function migrateDeliveryData($multiDeliveryOrderIds)
    {
        // 获取不在多条 delivery 订单列表中的订单
        DB::table('outbound_order_deliveries')
            ->whereNull('deleted_at')
            ->whereNotIn('order_id', $multiDeliveryOrderIds)  // 修改这里，只处理不在多条 delivery 列表中的订单
            ->chunkById(1000, function ($deliveries) {
                // 按 order_id 分组 deliveries
                $deliveryByOrderId = [];
                foreach ($deliveries as $delivery) {
                    $deliveryByOrderId[$delivery->order_id][] = $delivery;
                }

                $this->infoAndLog('开始迁移 delivery 数据: ' . implode(',', $deliveries->pluck('id')->toArray()));

                // 获取订单数据
                $orders = DB::table('outbound_orders')
                    ->whereIn('id', array_keys($deliveryByOrderId))  // 修改这里，使用 deliveryByOrderId 的键
                    ->get();

                // 构建批量更新数据
                $orderIds = array_keys($deliveryByOrderId);
                $fields = [
                    'shipping_channel_key', 'warehouse_code', 'reference_1',
                    'reference_2', 'third_part_order_id', 'packing_slip_url',
                    'bill_of_landing', 'sub_box_type', 'ship_from', 'custom_channel',
                ];

                foreach ($fields as $field) {
                    $cases = [];
                    foreach ($orders as $order) {
                        if (!isset($deliveryByOrderId[$order->id])) {
                            continue;
                        }
                        $delivery = $deliveryByOrderId[$order->id][0];

                        $value = match ($field) {
                            'ship_from' =>  $delivery->ship_from ? "'" . $delivery->ship_from . "'::json" : null,
                            'sub_box_type',
                            'custom_channel' => $delivery->{$field} . '::smallint',
                            'shipping_channel_key',
                            'warehouse_code',
                            'reference_1',
                            'reference_2',
                            'third_part_order_id',
                            'packing_slip_url',
                            'bill_of_landing' => "'" . str_replace("'", "''", $delivery->{$field}) . "'",
                            default => $delivery->{$field} /** @phpstan-ignore-line */
                        };

                        if ($value === null) {
                            continue;
                        }
                        $cases[] = "WHEN {$order->id} THEN {$value}";
                    }

                    if (!empty($cases)) {
                        try {
                            DB::table('outbound_orders')
                                ->whereIn('id', $orderIds)
                                ->update([
                                    $field => DB::raw("CASE id " . implode(' ', $cases) . " END")
                                ]);
                        } catch (\Exception $e) {
                            $this->infoAndLog('迁移 delivery 数据失败: ' . $e->getMessage());
                            Helper::writeLog('debug', $cases);
                        }
                    }
                }
            });
    }

    public function migrateMultiDeliveryData($orderIds)
    {
        $this->infoAndLog('开始迁移一对多的 delivery 数据: ' . implode(',', $orderIds));

        // 获取订单数据
        $orders = DB::table('outbound_orders')
            ->whereIn('id', $orderIds)
            ->get();

        // 循环处理每个订单
        foreach ($orders as $order) {
            $deliveries = DB::table('outbound_order_deliveries')
                ->where('order_id', $order->id)
                ->whereNull('deleted_at')
                ->get();
            foreach ($deliveries as $delivery) {

                $order = DB::table('outbound_orders')
                    ->where('id', $order->id)
                    ->first();

                // 更新 orders 表
                try {
                    DB::table('outbound_orders')
                        ->where('id', $order->id)
                        ->update([
                            'shipping_channel_key' => $order->shipping_channel_key ? str_limit(implode(',', [$order->shipping_channel_key, $delivery->shipping_channel_key]), 100) : $delivery->shipping_channel_key,
                            'warehouse_code' => $order->warehouse_code ? str_limit(implode(',', [$order->warehouse_code, $delivery->warehouse_code]), 100) : $delivery->warehouse_code,
                            'reference_1' => $order->reference_1 ? str_limit(implode(',', [$order->reference_1, $delivery->reference_1]), 100) : $delivery->reference_1,
                            'reference_2' => $order->reference_2 ? str_limit(implode(',', [$order->reference_2, $delivery->reference_2]), 100) : $delivery->reference_2,
                            'third_part_order_id' => $order->third_part_order_id ? str_limit(implode(',', [$order->third_part_order_id, $delivery->third_part_order_id]), 100) : $delivery->third_part_order_id,
                            'packing_slip_url' => $order->packing_slip_url ? str_limit(implode(',', [$order->packing_slip_url, $delivery->packing_slip_url]), 100) : $delivery->packing_slip_url,
                            'bill_of_landing' => $order->bill_of_landing ? str_limit(implode(',', [$order->bill_of_landing, $delivery->bill_of_landing]), 100) : $delivery->bill_of_landing,
                            'sub_box_type' => $delivery->sub_box_type,
                            'ship_from' => $delivery->ship_from,
                            'custom_channel' => $delivery->custom_channel,
                        ]);
                } catch (\Exception $e) {
                    Helper::writeLog('migrate-delivery-data', $e->getMessage());
                }
            }
        }
    }


    public function updateDeliveryItemsSnowflakeId()
    {

        $snowflake = new Snowflake(config('snowflake.datacenter_id'), config('snowflake.worker_id'));
        $snowflake->setSequenceResolver(new LaravelSequenceResolver(Cache::store('redis')));

        // 获取需要更新的总记录数
        $total = DB::table('outbound_order_delivery_items')
            ->where('id', '<', 1000000000)
            ->count();

        // 创建进度条
        $bar = $this->output->createProgressBar($total);
        $bar->start();

        // 把 outboud_order_delivery_items 表 不是雪花id 的， 更新为雪花id
        DB::table('outbound_order_delivery_items')
            ->where('id', '<', 1000000000)
            ->chunkById(1000, function ($deliveryItems) use ($snowflake, $bar) {
                $idMap = [];
                try {
                    DB::transaction(function () use ($deliveryItems, $snowflake, $bar, $idMap) {
                        foreach ($deliveryItems as $deliveryItem) {
                            $originId = $deliveryItem->id;
                            $idMap[$originId] = $snowflake->id();
                            DB::table('outbound_order_delivery_items')
                                ->where('id', $originId)
                                ->update(['id' => $idMap[$originId]]);

                            // 更新进度条
                            $bar->advance();
                        }

                        // 更新 outbound_order_delivery_item_new_barcodes 表中的 item_id
                        DB::table('outbound_order_item_new_barcodes')
                            ->whereIn('item_id', array_keys($idMap))
                            ->update(['item_id' => DB::raw("CASE item_id " . implode(' ', array_map(function ($id, $newId) {
                                    return "WHEN $id THEN $newId";
                                }, array_keys($idMap), array_values($idMap))) . " END")]);
                    });
                } catch (\Throwable $e) {
                    Helper::writeLog('migrate-delivery-data', sprintf(
                        '更新 outbound_order_delivery_items 表 ID失败: %s, idMap: %s',
                        $e->getMessage(),
                        json_encode($idMap)
                    ));
                }
            });

        // 完成进度条
        $bar->finish();
        $this->line('');
    }

    public function migrateDeliveryItemsToOutboundItems()
    {
        // 获取 delivery_items 数据
        DB::table('outbound_order_delivery_items')
            ->chunkById(1000, function ($deliveryItems) {
                try {
                    DB::transaction(function () use ($deliveryItems) {
                        // 获取所有 delivery_id
                        $deliveryIds = $deliveryItems->pluck('delivery_id')->unique()->toArray();

                        // 批量获取 delivery 和 order_id 的映射关系
                        $deliveryOrderMap = DB::table('outbound_order_deliveries')
                            ->whereNull('deleted_at')
                            ->whereIn('id', $deliveryIds)
                            ->pluck('order_id', 'id')
                            ->toArray();

                        $batch = [];
                        foreach ($deliveryItems as $deliveryItem) {
                            // 通过 delivery_id 获取 order_id
                            $orderId = $deliveryOrderMap[$deliveryItem->delivery_id] ?? null;

                            if (!$orderId) {
                                $this->infoAndLog("警告：找不到 delivery_id {$deliveryItem->delivery_id} 对应的 order_id");
                                continue;
                            }

                            $batch[] = [
                                'id' => $deliveryItem->id,
                                'orderable_id' => $orderId,  // 使用查找到的 order_id
                                'orderable_type' => BulkOutboundOrder::class,
                                'count' => $deliveryItem->count,
                                'commodity_id' => $deliveryItem->commodity_id,
                                'new_barcode' => $deliveryItem->new_barcode,
                                'created_at' => $deliveryItem->created_at,
                                'updated_at' => $deliveryItem->updated_at,
                                'lock_status' => $deliveryItem->lock_status,
                            ];
                        }

                        if (!empty($batch)) {
                            DB::table('order_items')->insert($batch);
                        }
                    });
                } catch (\Throwable $e) {
                    \App\Helper::writeLog('migrate_delivery_data', sprintf(
                        '迁移 delivery_items 数据到 order_items 表失败: %s',
                        $e->getMessage()
                    ));
                }
            });
    }

    public function updateOrderAddress()
    {
        DB::table('order_addresses')
            ->whereIn('orderable_type', [
                'App\BulkOutboundOrderDelivery', 'App\OutboundOrderDelivery'
            ])
            ->chunkById(1000, function ($addresses) {
                try {
                    DB::transaction(function () use ($addresses) {
                        // 获取所有 delivery_id
                        $deliveryIds = $addresses->pluck('orderable_id')->unique()->toArray();

                        // 批量获取 delivery 和 order_id 的映射关系
                        $deliveryOrderMap = DB::table('outbound_order_deliveries')
                            ->whereIn('id', $deliveryIds)
                            ->pluck('order_id', 'id')
                            ->toArray();

                        $updateCases = [];
                        $updateIds = [];

                        foreach ($addresses as $address) {
                            // 通过 delivery_id 获取 order_id
                            $orderId = $deliveryOrderMap[$address->orderable_id] ?? null;

                            if (!$orderId) {
                                $this->infoAndLog("警告：找不到 delivery_id {$address->orderable_id} 对应的 order_id");
                                continue;
                            }

                            $updateIds[] = $address->id;
                            $updateCases[] = "WHEN id = {$address->id} THEN {$orderId}";
                        }

                        if (!empty($updateCases)) {
                            DB::table('order_addresses')
                                ->whereIn('id', $updateIds)
                                ->update([
                                    'orderable_id' => DB::raw("CASE " . implode(' ', $updateCases) . " END"),
                                    'orderable_type' => BulkOutboundOrder::class
                                ]);
                        }
                    });
                } catch (\Throwable $e) {
                    \App\Helper::writeLog('migrate_delivery_data', sprintf(
                        '更新 order_addresses 表失败: %s',
                        $e->getMessage()
                    ));
                }
            });
    }


    public function updateDeliveryBox()
    {
        DB::table('outbound_order_boxes')
            ->chunkById(1000, function ($boxes) {
                try {
                    DB::transaction(function () use ($boxes) {
                        // 获取所有 delivery_id
                        $deliveryIds = $boxes->pluck('delivery_id')->unique()->toArray();

                        // 批量获取 delivery 和 order_id 的映射关系
                        $deliveryOrderMap = DB::table('outbound_order_deliveries')
                            ->whereIn('id', $deliveryIds)
                            ->pluck('order_id', 'id')
                            ->toArray();

                        $updateCases = [];
                        $updateIds = [];

                        foreach ($boxes as $box) {
                            // 通过 delivery_id 获取 order_id
                            $orderId = $deliveryOrderMap[$box->delivery_id] ?? null;

                            if (!$orderId) {
                                $this->infoAndLog("警告：找不到 delivery_id {$box->delivery_id} 对应的 order_id");
                                continue;
                            }

                            $updateIds[] = $box->id;
                            $updateCases[] = "WHEN id = {$box->id} THEN {$orderId}";
                        }

                        if (!empty($updateCases)) {
                            DB::table('outbound_order_boxes')
                                ->whereIn('id', $updateIds)
                                ->update([
                                    'order_id' => DB::raw("CASE " . implode(' ', $updateCases) . " END"),
                                ]);
                        }
                    });
                } catch (\Throwable $e) {
                    \App\Helper::writeLog('migrate_delivery_data', sprintf(
                        '更新 outbound_order_boxes 表失败: %s',
                        $e->getMessage()
                    ));
                }
            });
    }
}
