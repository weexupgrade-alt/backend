<?php

namespace App\Services\ExcelReader;

use App\BulkOutboundOrder;
use App\OutboundOrderDelivery;
use App\OutboundOrderDeliveryItem;
use App\Commodity;
use App\Exceptions\LogicException;
use App\Helper;
use App\Models\OutboundOrderDeliveryItemNewBarcode;
use App\OrderAddress;
use App\Services\AsyncTask\AsyncTaskService;
use App\Services\AsyncTask\ExcelReader\BulkOutboundOrderTransferExcelReader;
use App\Services\BackendTask\BackendTaskService;
use App\Services\Notify\Feishu;
use App\Warehouse;
use Exception;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Maatwebsite\Excel\Concerns\WithHeadingRow;
use Maatwebsite\Excel\Concerns\WithColumnLimit;
use Maatwebsite\Excel\Facades\Excel;
use Maatwebsite\Excel\Imports\HeadingRowFormatter;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\ToCollection;

class BulkOutboundOrderTransferReader extends ExcelReader implements WithColumnLimit, WithHeadingRow
{
    private array $map = [
        '至美通仓库代码'    => 'warehouse_id',
        '仓库名称'          => 'shipto|company_name',
        '仓库编码'          => 'warehouse_code',
        '订单号'            => 'third_part_order_id',
        '收件地址1'         => 'shipto|street1',
        '收件地址2'         => 'shipto|street2',
        '收件国家'          => 'shipto|country',
        '收件州'            => 'shipto|state',
        '收件城市'          => 'shipto|city',
        '收件邮编'          => 'shipto|postal_code',
        '参考号1'           => 'reference_1',
        '产品条码'          => 'barCode',
        '数量'              => 'count',
        '产品新条码'        => 'newBarCodes',
    ];

    public function __construct()
    {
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
        return BulkOutboundOrderTransferExcelReader::class;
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
        try {
            DB::beginTransaction();

            $modelName = $this->newOrder();
            $order = new $modelName();
            $warehouse = Warehouse::byCode($orderData['warehouse_id']);
            if (!$warehouse) {
                throw new LogicException("仓库代码为「" . $orderData['warehouse_id'] . "」的仓库不存在, 请检查后重新上传");
            }
            $order->warehouse_id = $warehouse->id;
            $order->user_id = $userId;
            $order->order_type = BulkOutboundOrder::TYPE_TRANSFER;
            $order->save();

            // 构造发货单
            $deliveryData = [
                'warehouse_code'        => $orderData['warehouse_code'],
                'third_part_order_id'   => $orderData['third_part_order_id'],
                'reference_1'           => $orderData['reference_1'],
            ];
            $delivery = new OutboundOrderDelivery($deliveryData);
            $order->deliveries()->save($delivery);

            $addressData = [
                'company_name'  => $orderData['shipto|company_name'],
                'street1'       => $orderData['shipto|street1'],
                'street2'       => $orderData['shipto|street2'] ?: null,
                'country'       => $orderData['shipto|country'],
                'state'         => $orderData['shipto|state'],
                'city'          => $orderData['shipto|city'],
                'postal_code'   => $orderData['shipto|postal_code'],
            ];
            $deliveryAddress = new OrderAddress($addressData);
            $delivery->shipTo()->save($deliveryAddress);

            foreach ($orderData['commodities'] as $row) {
                $commodity = $this->commodityQuery()
                    ->where('barCode', $row['barCode'])
                    ->where('user_id', $userId)
                    ->first();
                if (!$commodity) {
                    throw new LogicException("条码为「" . $row['barCode'] . "」的产品不存在, 请检查后重新上传");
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
                $deliveryItem = new OutboundOrderDeliveryItem([
                    'commodity_id' => $commodity->id,
                    'count' => $row['count'],
                ]);
                /** @psalm-suppress InvalidArgument */
                $delivery->items()->save($deliveryItem);

                // 保存新条码
                foreach ($newBarCodeDataArr as $newBarcode) {
                    $deliveryItem->newBarcodes()->save(new OutboundOrderDeliveryItemNewBarcode([
                        'new_barcode' => $newBarcode['new_barcode'],
                        'count' => $newBarcode['count'],
                    ]));
                }
            }
            $service = BackendTaskService::makeFromExisted($id);
            $proJob = $service->processJob($orderData['identifier']);
            if (!$proJob) {
                DB::rollBack();
                return false;
            }
            DB::commit();
            return true;
        } catch (LogicException $e) {
            DB::rollBack();
            throw new LogicException($e->getMessage());
        } catch (Exception $e) {
            $message = $e->getMessage();
            $traceText = $e->getTraceAsString();
            Feishu::sendNotifyText(
                "异步导入异常信息 {$message}，trace：" . str_limit($traceText, 1000),
                Feishu::LEVEL_WARN
            );
            Helper::writeLog('async_excel_writer_log', $message);
            DB::rollBack();
            throw new Exception($e->getMessage());
        }
    }
}
