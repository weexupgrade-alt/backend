<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Carbon;

// phpcs:ignoreFile
/**
 * @psalm-suppress all
 */

class MigrateBoxDataToOrderCommand extends Command
{
    private function infoAndLog($message)
    {
        $this->info($message);
        \App\Helper::writeLog('migrate_box_data', $message);
    }

    protected $signature = 'migrate:box-data';
    protected $description = '将箱子层数据迁移到订单层，针对三方订单';


    /**
     * 获取多个箱子的 三方订单ID
     * @return array 多箱三方订单ID数组
     */
    public function getMultiBoxThirdPartyOrders()
    {
        // 使用JOIN查询同时过滤多箱和三方订单条件
        $orderIds = DB::table('outbound_orders as o')
            ->select('o.id')
            ->join('outbound_order_boxes as b', 'o.id', '=', 'b.order_id')
            ->whereIn('o.order_type', ['customer_label', 'bill_to_third'])
            ->whereNull('b.deleted_at')
            ->groupBy('o.id')
            ->havingRaw('count(b.id) > 1') // 多箱条件
            ->orderBy('o.id')
            ->pluck('id')
            ->toArray();

        $this->infoAndLog('获得多箱三方订单ID数量: ' . count($orderIds));

        return $orderIds;
    }

    /**
     * 执行命令
     */
    public function handle()
    {
        $this->info('开始迁移箱子数据到订单层...');

        // 1. 获取多箱三方订单ID
        $multiBoxThirdPartyOrderIds = $this->getMultiBoxThirdPartyOrders();

        // 2. 迁移多箱三方订单数据
        if (!empty($multiBoxThirdPartyOrderIds)) {
            $this->migrateMultiBoxData($multiBoxThirdPartyOrderIds);
        }

        // 3. 迁移单箱三方订单数据（批量处理）
        $this->migrateSingleBoxThirdPartyData($multiBoxThirdPartyOrderIds);

        $this->info('箱子数据迁移完成！');
    }

    /**
     * 迁移单箱三方订单数据（批量处理，不一次性加载所有ID）
     *
     * @param array $multiBoxOrderIds 多箱订单ID数组（用于排除）
     */
    public function migrateSingleBoxThirdPartyData($multiBoxOrderIds)
    {
        $this->infoAndLog('开始迁移单箱三方订单数据...');
        $totalProcessed = 0;


        // 创建临时表存储多箱订单ID
        $tempTable = 'temp_multi_box_orders_' . uniqid();
        DB::statement("CREATE TEMPORARY TABLE {$tempTable} (order_id BIGINT PRIMARY KEY)");

        // 分批插入数据到临时表
        foreach (array_chunk($multiBoxOrderIds, 1000) as $chunk) {
            $insertData = array_map(function($id) {
                return ['order_id' => $id];
            }, $chunk);
            DB::table($tempTable)->insert($insertData);
        }

        $this->infoAndLog('已创建临时表存储 ' . count($multiBoxOrderIds) . ' 个多箱订单ID');

        // 使用高效的JOIN查询代替whereNotIn，并分批处理单箱订单
        $query = "SELECT o.id FROM outbound_orders o
                  JOIN outbound_order_boxes b ON o.id = b.order_id
                  LEFT JOIN {$tempTable} t ON o.id = t.order_id
                  WHERE t.order_id IS NULL
                  AND o.order_type IN ('customer_label', 'bill_to_third')
                  AND b.deleted_at IS NULL
                  GROUP BY o.id
                  HAVING COUNT(b.id) = 1
                  ORDER BY o.id";

        // 在事务中使用游标
        DB::beginTransaction();

        try {
            // 声明游标必须在事务块内
            DB::statement("DECLARE single_box_cursor CURSOR FOR {$query}");

            $batchSize = 1000;
            $processing = true;

            while ($processing) {
                // 获取下一批数据
                $result = DB::select("FETCH {$batchSize} FROM single_box_cursor");

                if (empty($result)) {
                    $processing = false;
                    continue;
                }

                // 提取ID并处理
                $batchIds = array_column($result, 'id');
                $this->migrateSingleBoxData($batchIds);

                $totalProcessed += count($batchIds);
                $this->infoAndLog("已处理 {$totalProcessed} 个单箱三方订单");
            }

            // 关闭游标
            DB::statement("CLOSE single_box_cursor");

            // 提交事务
            DB::commit();
        } catch (\Exception $e) {
            // 回滚事务
            DB::rollBack();

            // 记录错误
            $this->infoAndLog("处理单箱三方订单出错: " . $e->getMessage());

            // 如果有临时表，删除它
            if (!empty($multiBoxOrderIds)) {
                DB::statement("DROP TABLE IF EXISTS {$tempTable}");
            }

            throw $e;
        }

        // 如果有临时表，删除掉
        if (!empty($multiBoxOrderIds)) {
            try {
                DB::statement("DROP TABLE IF EXISTS {$tempTable}");
            } catch (\Exception $e) {
                $this->infoAndLog("删除临时表失败: " . $e->getMessage());
            }
        }

        $this->infoAndLog("单箱三方订单处理完成，总共处理: {$totalProcessed} 个订单");
    }

    /**
     * 迁移单箱订单数据
     *
     * @param array $orderIds 订单ID数组
     */
    public function migrateSingleBoxData($orderIds)
    {
        $this->infoAndLog('处理批次单箱订单数据，数量: ' . count($orderIds));

        try {
            // 批量获取订单的箱子数据
            $boxes = DB::table('outbound_order_boxes')
                ->whereIn('order_id', $orderIds)
                ->whereNull('deleted_at')
                ->get();

            // 按订单ID分组箱子数据
            $boxesByOrderId = [];
            foreach ($boxes as $box) {
                $boxesByOrderId[$box->order_id] = $box;
            }

            // 批量获取订单元数据
            $orders = DB::table('outbound_orders')
                ->select(['id', 'meta'])
                ->whereIn('id', array_keys($boxesByOrderId))
                ->get();

            // 按订单ID组织订单元数据
            $orderMetaMap = [];
            foreach ($orders as $order) {
                $orderMetaMap[$order->id] = json_decode($order->meta ?? '{}', true);
                if (!is_array($orderMetaMap[$order->id])) {
                    $orderMetaMap[$order->id] = [];
                }
            }

            // 准备批量更新数据
            $updateData = [];

            // 预处理所有订单的更新数据
            foreach ($boxesByOrderId as $orderId => $box) {
                if (!$box) {
                    continue;
                }

                // 处理meta字段
                $orderMeta = $orderMetaMap[$orderId] ?? [];
                $boxMeta = json_decode($box->meta ?? '{}', true);
                $metaValue = null;

                if (is_array($boxMeta)) {
                    $mergedMeta = array_merge($orderMeta, $boxMeta);
                    // 记录原箱子ID，方便后续追踪
                    $mergedMeta['original_box_id'] = $box->id;
                    $metaValue = json_encode($mergedMeta);
                }

                // 为这个订单创建更新数据
                $updateData[] = [
                    'id' => $orderId,
                    'package_id' => $box->packing_material_id ?? 0, // 设置默认值为0，避免null值违反非空约束
                    'weight' => $box->weight !== null && is_numeric($box->weight)
                              ? min((float)$box->weight, 999999.99) // 限制最大值为999999.99 (NUMERIC(8,2)的上限)
                              : 0, // 非数字或null则置为0
                    'tracking_no' => $box->tracking_no,
                    'label_image_url' => $box->label_image_url,
                    'package_type' => $box->package_type,
                    'meta' => $metaValue
                ];
            }

            // 一次性批量更新
            if (!empty($updateData)) {
                // 使用批量更新方法
                $this->batchUpdate('outbound_orders', $updateData, 'id');
                $this->infoAndLog("已一次性批量更新 " . count($updateData) . " 个单箱订单的所有字段");
            }
        } catch (\Exception $e) {
            $this->infoAndLog('处理单箱订单数据批量失败: ' . $e->getMessage());
            throw $e;
        }
    }

    /**
     * 批量更新数据库表
     */
    private function batchUpdate($table, $values, $index)
    {
        if (empty($values)) {
            return 0;
        }

        // 生成临时表名称
        $tempTable = "temp_" . uniqid();

        try {
            // 获取字段列表（除主键外）
            $firstRow = reset($values);
            $fields = array_keys($firstRow);
            $fields = array_filter($fields, function($field) use ($index) {
                return $field !== $index;
            });

            // 将数据插入临时表以用于批量更新
            // 创建临时表
            $createTempTableSql = "CREATE TEMPORARY TABLE {$tempTable} AS SELECT ";
            $createTempTableSql .= implode(", ", array_merge([$index], $fields));
            $createTempTableSql .= " FROM {$table} WHERE 1=0";

            DB::statement($createTempTableSql);

            // 将数据批量插入临时表
            DB::table($tempTable)->insert($values);

            // 构建批量更新SQL，从临时表更新到目标表
            $updateSql = "UPDATE {$table} SET ";
            $setStatements = [];

            foreach ($fields as $field) {
                $setStatements[] = "{$field} = temp.{$field}";
            }

            $updateSql .= implode(", ", $setStatements);
            $updateSql .= " FROM {$tempTable} as temp WHERE {$table}.{$index} = temp.{$index}";

            // 执行更新
            $affected = DB::statement($updateSql);

            // 删除临时表
            DB::statement("DROP TABLE IF EXISTS {$tempTable}");

            return $affected;
        } catch (\Exception $e) {
            // 不要尝试删除临时表，让外层事务处理回滚所有操作
            // 记录错误信息
            $this->infoAndLog('批量更新失败: ' . $e->getMessage());
            throw $e;
        }
    }

    /**
     * 迁移多箱订单数据
     *
     * @param array $orderIds 订单ID数组
     */
    public function migrateMultiBoxData($orderIds)
    {
        $this->infoAndLog('开始迁移多箱订单数据...');

        // 分批处理，每次处理1000个订单
        foreach (array_chunk($orderIds, 1000) as $batchOrderIds) {
            DB::beginTransaction();

            try {
                // 批量获取订单的所有箱子
                $boxesByOrderId = [];
                $boxes = DB::table('outbound_order_boxes')
                    ->whereIn('order_id', $batchOrderIds)
                    ->whereNull('deleted_at')
                    ->orderBy('id')  // 确保顺序一致，以便取第一个箱子的数据
                    ->get();

                // 按订单ID分组
                foreach ($boxes as $box) {
                    $boxesByOrderId[$box->order_id][] = $box;
                }

                // 批量获取订单 meta 数据
                $orders = DB::table('outbound_orders')
                    ->select(['id', 'meta'])
                    ->whereIn('id', array_keys($boxesByOrderId))
                    ->get();

                // 按订单ID组织订单 meta 数据
                $orderMetaMap = [];
                foreach ($orders as $order) {
                    $orderMetaMap[$order->id] = json_decode($order->meta ?? '{}', true);
                    if (!is_array($orderMetaMap[$order->id])) {
                        $orderMetaMap[$order->id] = [];
                    }
                }

                // 准备批量更新数据
                $updateData = [];
                foreach ($boxesByOrderId as $orderId => $orderBoxes) {
                    // 获取第一个箱子的数据
                    $firstBox = $orderBoxes[0];

                    // 计算所有箱子的总重量
                    $totalWeight = 0;
                    foreach ($orderBoxes as $box) {
                        if (!empty($box->weight)) {
                            $totalWeight += (float)$box->weight;
                        }
                    }

                    // 获取订单当前meta
                    $orderMeta = $orderMetaMap[$orderId] ?? [];

                    // 将箱子数据存入meta
                    $boxesData = [];

                    foreach ($orderBoxes as $box) {
                        $boxData = (array)$box;

                        // 处理meta字段，避免嵌套json
                        if (isset($boxData['meta']) && !empty($boxData['meta'])) {
                            $boxMeta = json_decode($boxData['meta'], true);
                            if (is_array($boxMeta)) {
                                $boxData['meta_decoded'] = $boxMeta;
                            }
                            unset($boxData['meta']);  // 删除原始json字符串
                        }

                        $boxesData[] = $boxData;
                    }

                    // 更新meta信息
                    $orderMeta['multi_box'] = true;
                    $orderMeta['box_count'] = count($orderBoxes);
                    $orderMeta['boxes'] = $boxesData;  // 存储完整的箱子数据

                    // 添加到更新数据
                    $updateData[] = [
                        'id' => $orderId,
                        'package_id' => $firstBox->packing_material_id ?? 0, // 设置默认值为0，避免null值违反非空约束
                        'weight' => $totalWeight,
                        'tracking_no' => $firstBox->tracking_no,
                        'label_image_url' => $firstBox->label_image_url,
                        'package_type' => $firstBox->package_type,
                        'meta' => json_encode($orderMeta),
                    ];
                }

                // 一次性批量更新
                if (!empty($updateData)) {
                    // 使用批量更新方法
                    $this->batchUpdate('outbound_orders', $updateData, 'id');
                    $this->infoAndLog("已一次性批量更新 " . count($updateData) . " 个多箱订单的所有字段");
                }

                DB::commit();
                $this->infoAndLog("已批量处理 " . count($updateData) . " 个多箱订单");
            } catch (\Exception $e) {
                DB::rollBack();
                $this->infoAndLog('处理多箱订单数据批量失败: ' . $e->getMessage());
                throw $e;
            }
        }

        $this->infoAndLog('多箱订单数据迁移完成！');
    }
}
