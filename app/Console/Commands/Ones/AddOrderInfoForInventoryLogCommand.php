<?php

namespace App\Console\Commands\Ones;

use App\Helper;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

// /@codingStandardsIgnoreStart
class AddOrderInfoForInventoryLogCommand extends Command
{
    protected $signature = 'add:order-info-for-inventory-log';

    protected $description = 'Add order info for inventory log';

    private function infoAndLog($message)
    {
        $this->line($message);
        Helper::writeLog('tmp', $message);
    }
    public function handle(): void
    {
        $batchSize = 3000;
        $lastId = 680327703178809344;
        $startDate = '2024-10-17 00:00:00';
        $totalUpdated = 0;
        while (true) {
            // 1. 分批读取日志
            $logs = DB::table('warehouse_inventory_logs')
                ->where('created_at', '>=', $startDate)
                ->where('id', '>=', $lastId) //主要为了提升查询速度
                ->whereIn('change_method', ['bulk-outbound-order', 'outbound-order'])
                ->whereNull('order_id')
                ->orderBy('id')
                ->limit($batchSize)
                ->get();

            $this->infoAndLog("本批次读取日志数量：" . $logs->count());

            if ($logs->isEmpty()) {
                break;
            }

            $orderIdMap = [];
            $logIdToOrderId = [];
            // 2. 解析 remark 获取 orderId
            foreach ($logs as $log) {
                // 参考 InventoryCheck3.php，兼容新老数据
                $remark = $log->remark ?? '';
                $orderId = str_replace('出库单单号：', '', $remark);
                $orderId = str_replace('订单号：', '', $orderId);
                if ($orderId) {
                    $orderIdMap[$orderId] = null;
                    $logIdToOrderId[$log->id] = $orderId;
                }
            }

            if (empty($orderIdMap)) {
                $lastId = $logs->last()->id;
                continue;
            }

            // 3. 批量查订单表
            $orders = DB::table('outbound_orders')
                ->whereIn('orderId', array_keys($orderIdMap))
                ->select('id', 'orderId', 'order_type') /** @psalm-suppress TooManyArguments */
                ->get();
            foreach ($orders as $order) {
                $orderIdMap[$order->orderId] = [
                    'id' => $order->id,
                    'orderId' => $order->orderId,
                    'order_type' => $order->order_type,
                ];
            }

            // 4. 批量更新日志
            $updates = [];
            foreach ($logIdToOrderId as $logId => $orderId) {
                $orderInfo = $orderIdMap[$orderId] ?? null;
                if ($orderInfo) {
                    $updates[] = [
                        'id' => $logId,
                        'order_id' => $orderInfo['id'],
                        'order_no' => $orderInfo['orderId'],
                        'order_type' => $orderInfo['order_type'],
                    ];
                }
            }

            if (!empty($updates)) {
                $ids = array_column($updates, 'id');
                $orderIdCases = '';
                $orderNoCases = '';
                $orderTypeCases = '';
                foreach ($updates as $update) {
                    $id = (int)$update['id'];
                    $orderIdVal = $update['order_id'] === null ? 'NULL' : (int)$update['order_id'];
                    $orderNoVal = $update['order_no'] === null ? 'NULL' : "'" . addslashes($update['order_no']) . "'";
                    $orderTypeVal = $update['order_type'] === null ? 'NULL' : "'" . addslashes($update['order_type']) . "'";
                    $orderIdCases  .= "WHEN $id THEN $orderIdVal ";
                    $orderNoCases  .= "WHEN $id THEN $orderNoVal ";
                    $orderTypeCases .= "WHEN $id THEN $orderTypeVal ";
                }
                $idsStr = implode(',', $ids);
                $sql = "UPDATE warehouse_inventory_logs SET "
                    . "order_id = CASE id $orderIdCases ELSE order_id END, "
                    . "order_no = CASE id $orderNoCases ELSE order_no END, "
                    . "order_type = CASE id $orderTypeCases ELSE order_type END "
                    . "WHERE id IN ($idsStr)";
                DB::statement($sql);
                $totalUpdated += count($updates);
                $this->infoAndLog("已累计更新日志数量：" . $totalUpdated);
            }

            $lastId = $logs->last()->id;
        }
    }
}

// @codingStandardsIgnoreEnd
