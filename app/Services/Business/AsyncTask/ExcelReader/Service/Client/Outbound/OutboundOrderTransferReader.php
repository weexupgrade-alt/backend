<?php

namespace App\Services\Business\AsyncTask\ExcelReader\Service\Client\Outbound;

use App\BulkOutboundOrder;
use App\Commodity;
use App\Exceptions\LogicException;
use App\Helper;
use App\Models\OutboundOrderDeliveryItemNewBarcode;
use App\OrderAddress;
use App\OrderItem;
use App\Services\Business\AsyncTask\ExcelReader\Manager\Client\Outbound\OutboundOrderTransferExcelReader;
use App\Services\Business\AsyncTask\ExcelReader\Service\ExcelReader;
use App\Services\Business\BackendTask\BackendTaskService;
use App\Services\Internal\Notify\Feishu;
use App\Warehouse;
use Exception;
use Illuminate\Support\Facades\DB;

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
        return BulkOutboundOrder::class;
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
        try {
            DB::beginTransaction();

            $modelName = $this->newOrder();
            $order = new $modelName();
            $order->warehouse_id = $orderData['warehouse_id'];
            $order->user_id = $userId;
            $order->order_type = BulkOutboundOrder::TYPE_TRANSFER;
            $order->save();
            $order->update([
                'warehouse_code'        => $orderData['warehouse_code'],
                'third_part_order_id'   => $orderData['third_part_order_id'],
                'reference_1'           => $orderData['reference_1'],
            ]);
            $order->warehouse_code = $orderData['warehouse_code'];
            $order->third_part_order_id = $orderData['third_part_order_id'];
            $order->reference_1 = $orderData['reference_1'];
            $order->save();

            $addressData = [
                'company_name'  => $orderData['shipto|company_name'],
                'street1'       => $orderData['shipto|street1'],
                'street2'       => $orderData['shipto|street2'] ?: null,
                'country'       => $orderData['shipto|country'],
                'state'         => $orderData['shipto|state'],
                'city'          => $orderData['shipto|city'],
                'postal_code'   => $orderData['shipto|postal_code'],
            ];
            $shipTo = new OrderAddress($addressData);
            $order->shipTo()->save($shipTo);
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
            $proJob = $service->processJob($orderData['identifier']);
            if (!$proJob) {
                DB::rollBack();
                return false;
            }
            DB::commit();
            return true;
        } catch (LogicException $e) {
            DB::rollBack();
            $service->dealFailedJobs($orderData['identifier'], $e);
            throw new LogicException(Helper::trans("exceptions.common.message", [
                'message' => $e->getMessage()
            ]));
        } catch (Exception $e) {
            $message = $e->getMessage();
            $traceText = $e->getTraceAsString();
            Feishu::sendNotifyText(
                "异步导入异常信息 {$message}",
                Feishu::LEVEL_WARN
            );
            Helper::writeLog(
                'async_excel_writer_log',
                "异步导入异常信息 {$message}，trace：" . str_limit($traceText, 1000)
            );
            DB::rollBack();
            throw new Exception(Helper::trans("exceptions.common.message", [
                'message' => $e->getMessage()
            ]));
        }
    }
}
