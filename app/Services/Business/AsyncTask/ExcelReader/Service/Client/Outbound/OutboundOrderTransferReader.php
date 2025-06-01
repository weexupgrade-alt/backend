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
use Maatwebsite\Excel\Concerns\WithColumnLimit;
use Maatwebsite\Excel\Concerns\WithHeadingRow;
use Maatwebsite\Excel\Imports\HeadingRowFormatter;

class OutboundOrderTransferReader extends ExcelReader implements WithColumnLimit, WithHeadingRow
{
    private array $map;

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
        HeadingRowFormatter::extend('custom', function ($value) {
            return $this->map[$value] ?? null;
        });
    }

    public function header(): array
    {
        return $this->map;
    }

    protected function excelReaderClass(): string
    {
        return OutboundOrderTransferExcelReader::class;
    }

    /**
     * 限制读取的最大列，优化导入速度
     * @link https://github.com/zipto/backend-app/issues/2853
     * @return string
     */
    public function endColumn(): string
    {
        return 'Z';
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
        try {
            DB::beginTransaction();

            $modelName = $this->newOrder();
            $order = new $modelName();
            $warehouse = Warehouse::byCode($orderData['warehouse_id']);
            if (!$warehouse) {
                //'warehouse-not-found' => '仓库代码为「:warehouse_id」的仓库不存在, 请检查后重新上传',
                throw new LogicException(__('outbound-orders.warehouse-not-found', ['warehouse_id' => $orderData['warehouse_id']]));
            }
            $order->warehouse_id = $warehouse->id;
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
                $commodity = $this->commodityQuery()
                    ->where('barCode', $row['barCode'])
                    ->where('user_id', $userId)
                    ->first();
                if (!$commodity) {
                    //    'barCode-not-found' => '条码为「:barCode」的产品不存在, 请检查后重新上传',
                    throw new LogicException(__('outbound-orders.barCode-not-found', ['barCode' => $row['barCode']]));
                }
                // 校验多条码是按照 条码*数量，多条码之前按照逗号来区分的
                $newBarCodeDataArr = [];
                if (isset($row['newBarCodes'])) {
                    $newBarCodes = explode(',', $row['newBarCodes']);
                    foreach ($newBarCodes as $newBarCode) {
                        $newBarCode = trim($newBarCode);
                        $newBarCodeData = explode('*', $newBarCode);
                        $newBarCodeDataArr [] = [
                            'new_barcode' => $newBarCodeData[0],
                            'count' => $newBarCodeData[1],
                        ];
                    }
                }
                $orderItem = new OrderItem([
                    'commodity_id' => $commodity->id,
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
