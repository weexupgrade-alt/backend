<?php

namespace App\Services\Business\AsyncTask\ExcelReader\Service\Client\Outbound;

use App\Commodity;
use App\Exceptions\LogicException;
use App\Helper;
use App\Models\OutboundOrderDeliveryItemNewBarcode;
use App\OrderAddress;
use App\OrderItem;
use App\OutboundOrder;
use App\Services\Business\AsyncTask\ExcelReader\Manager\Client\Outbound\OutboundOrderTransferExcelReader;
use App\Services\Business\AsyncTask\ExcelReader\Service\ExcelReader;
use App\Services\Business\BackendTask\BackendTaskService;
use App\Services\Internal\Notify\Feishu;
use App\Warehouse;
use Exception;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;
use Throwable;

class OutboundOrderTransferReader extends ExcelReader
{
    public array $map;

    public function __construct()
    {
        $this->map = [
           (string)__('outbound-orders.warehouse_id_t') => 'warehouse_id',
           (string)__('outbound-orders.shiptocompany_name_t') => 'shipto|company_name',
           (string)__('outbound-orders.warehouse_code_t') => 'warehouse_code',
           (string)__('outbound-orders.third_part_order_id_t') => 'third_part_order_id',
           (string)__('outbound-orders.shiptostreet1_t') => 'shipto|street1',
           (string)__('outbound-orders.shipto|street2_t') => 'shipto|street2',
           (string)__('outbound-orders.shipto|country_t') => 'shipto|country',
           (string)__('outbound-orders.shipto|state_t') => 'shipto|state',
           (string)__('outbound-orders.shipto|city_t') => 'shipto|city',
           (string)__('outbound-orders.shipto|postal_code_t') => 'shipto|postal_code',
           (string)__('outbound-orders.reference_1_t') => 'reference_1',
           (string)__('outbound-orders.barCode_t') => 'barCode',
           (string)__('outbound-orders.count_t') => 'count',
           (string)__('outbound-orders.newBarCodes_t') => 'newBarCodes',
        ];
    }

    public function header(): array
    {
        return $this->map;
    }

    protected function excelReaderClass(): string
    {
        return OutboundOrderTransferExcelReader::class;
    }

    public function newOrder()
    {
        return OutboundOrder::class;
    }

    public function commodityQuery()
    {
        return Commodity::query();
    }
    /**
     * 1. warehouse_id 存在
     * 2. barCode 有效
     * @param int $userId 当前用户ID（用于数据隔离）
     * @param array $data 包含 SKUs 和 barCodes 的数据
     * @return array
     */
    public function checkData(int $userId, array $data): array
    {
        $barCodes = [];
        $warehouseList = [];
        if (!empty($data['warehouses'])) {
            $warehouseList = Warehouse::query()
                ->whereIn('code', $data['warehouses'])
                ->select(['id', 'code'])
                ->get();
            $warehouseList = collect($warehouseList)->pluck('id', 'code')->toArray();
        }
        if (!empty($data['barCodes'])) {
            $barCodes = Commodity::query()
                ->whereIn('barCode', $data['barCodes'])
                ->where('user_id', $userId)
                ->select(['id', 'barCode'])
                ->get();
            $barCodes = collect($barCodes)->pluck('id', 'barCode')->toArray();
        }
        $result = [
            'barCodes' => $barCodes,
            'warehouseList' => $warehouseList,
        ];
        $hashInput = array_merge($barCodes, $warehouseList);
        sort($hashInput); // 保证顺序一致
        $result['hash'] = md5(json_encode($hashInput));
        return $result;
    }
    /**
     * User: Yan
     * @param array $orderData
     * @param int $userId
     * @param int $id
     * @return bool
     * @throws Exception
     * @throws LogicException
     * 异步导入插入数据方法
     */
    public function setRow(array $orderData, int $userId, int $id): bool
    {
        $service = BackendTaskService::makeFromExisted($id);
        $service->trySaveTaskStarted();// 任务开始
        $redisKey = Helper::REDIS_KEY_PREFIX . "import:outbound-transfer:{$id}:" . $orderData['identifier'];
        $orderId = Redis::get($redisKey);
        if (isset($orderData['delete']) && $orderData['delete'] === true) {
            $this->errorDelOrder($orderId, $redisKey);
            return true;
        }
        try {
            DB::beginTransaction();
            // 1. 创建主订单
            if (!empty($orderData['identifier']) && !$orderId) {
                $modelName = $this->newOrder();
                $order = new $modelName([
                    'warehouse_id'        => $orderData['warehouse_id'],
                    'user_id'             => $userId,
                    'order_type'          => OutboundOrder::TYPE_TRANSFER,
                    'warehouse_code'      => $orderData['warehouse_code'],
                    'third_part_order_id' => $orderData['third_part_order_id'],
                    'reference_1'         => $orderData['reference_1'],
                ]);
                $order->save();
                $addressData = [
                    'company_name' => $orderData['shipto|company_name'],
                    'street1'      => $orderData['shipto|street1'],
                    'street2'      => $orderData['shipto|street2'] ?: null,
                    'country'      => $orderData['shipto|country'],
                    'state'        => $orderData['shipto|state'],
                    'city'         => $orderData['shipto|city'],
                    'postal_code'  => $orderData['shipto|postal_code'],
                ];
                $shipTo = new OrderAddress($addressData);
                $order->shipTo()->save($shipTo);
                // 把该订单改为导入中状态（列表查询不可看） - 订单导入成功之后导入中状态修正为导入完成
                $order->import_status = self::$importStatusIng;
                $order->import_start_time = now();
                $order->save();
                Redis::set($redisKey, $order->id);
                // 新增在导入中状态的 Key list
                Redis::lpush($order::IMPORT_ING_ID_LIST_REDIS_KEY, $order->id);
            } else {
                // 既然创建过订单了，则直接取出订单
                $order = OutboundOrder::query()
                    ->withTrashed()
                    ->where('id', $orderId)
                    ->first();
                if (!$order) {
                    DB::rollBack();
                    throw new LogicException(__('outbound-orders.order-save-failed'));
                }
            }
            // 2. 填充商品数据
            foreach ($orderData['commodities'] as $row) {
                // 校验多条码是按照 条码*数量，多条码之前按照逗号来区分的
                $newBarCodeDataArr = $row['newBarCodeDataArr'];
                $orderItem = new OrderItem([
                    'commodity_id' => $row['commodity_id'],
                    'count' => $row['count'],
                ]);
                /** @psalm-suppress InvalidArgument */
                $order->items()->save($orderItem);
                // 保存新条码
                foreach ($newBarCodeDataArr as $newBarcode) {
                    $orderItem->newBarcodes()->save(new OutboundOrderDeliveryItemNewBarcode([
                        'new_barcode' => $newBarcode['new_barcode'],
                        'count' => $newBarcode['count'],
                    ]));
                }
            }
            // 如果end为true，则表示这一个单结束
            if (isset($orderData['end']) && $orderData['end'] === true) {
                $proJob = $service->processJob($orderData['identifier']);
                if (!$proJob) {
                    DB::rollBack();
                    return false;
                }
                // 订单导出成功 修正状态为导入完成
                $order->import_status = self::$importStatusEd;
                $order->import_end_time = now();
                $order->save();
                Redis::del($redisKey);
                // 从正在进行导入的订单ID列表中移除当前订单ID
                Redis::lrem(
                    $order::IMPORT_ING_ID_LIST_REDIS_KEY,
                    0,
                    $order->id
                );
            }
            DB::commit();
            return true;
        } catch (LogicException $e) {
            DB::rollBack();
            $this->errorDelOrder($orderId, $redisKey);
            $service->dealFailedJobs($orderData['identifier'], $e);
            throw new LogicException(Helper::trans("exceptions.common.message", [
                'message' => $e->getMessage()
            ]));
        } catch (Throwable $e) {
            $message = $e->getMessage();
            $traceText = $e->getTraceAsString();
            Feishu::sendNotifyText(
            // @codingStandardsIgnoreLine
                "异步导入异常信息 {$message}",
                Feishu::LEVEL_WARN
            );
            Helper::writeLog(
                'async_excel_writer_log',
                // @codingStandardsIgnoreLine
                "异步导入异常信息 {$message}，trace：" . str_limit($traceText, 1000)
            );
            DB::rollBack();
            $this->errorDelOrder($orderId, $redisKey);
            throw new LogicException(Helper::trans("exceptions.common.message", [
                'message' => $e->getMessage()
            ]));
        }
    }

    /**
     * @param $orderId
     * @param $redisKey
     * @return bool
     * 正常异常情况，清理脏数据方法
     */
    public function errorDelOrder($orderId, $redisKey): bool
    {
        if (!$orderId) {
            Helper::writeLog('async_excel_writer_log', [
                // @codingStandardsIgnoreLine
                'msg' => '出库单-批量中转回滚失败：Redis 无记录 ' . $redisKey
            ]);
            return false;
        }
        $order = OutboundOrder::query()
            ->withTrashed()
            ->where('id', $orderId)
            ->first();
        DB::transaction(function () use ($order) {
            if ($order) {
                try {
                    $order->shipTo()->delete();
                } catch (Throwable $e) {
                    Helper::writeLog('async_excel_writer_log', [
                        // @codingStandardsIgnoreLine
                        'msg' => "删除 shipTo 失败: {$order->id}",
                        'error' => $e->getMessage(),
                    ]);
                }
                $order->items()->each(function ($item) use ($order) {
                    try {
                        $item->newBarcodes()->delete();
                        $item->delete();
                    } catch (Throwable $e) {
                        Helper::writeLog('async_excel_writer_log', [
                            // @codingStandardsIgnoreLine
                            'msg' => "删除 OrderItem 失败: {$order->id}-{$item->id}",
                            'error' => $e->getMessage(),
                        ]);
                    }
                });
                $order->delete();
            }
        });
        Redis::del($redisKey);
        // 从正在进行导入的订单ID列表中移除当前订单ID
        Redis::lrem(
            OutboundOrder::IMPORT_ING_ID_LIST_REDIS_KEY,
            0,
            $orderId
        );
        return true;
    }
}
