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
                throw new LogicException(Helper::trans('outbound-order-transfer.set-row.warehouse-not-exist', [
                    'code' => $orderData['warehouse_id']
                ]));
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
                    throw new LogicException(Helper::trans('outbound-order-transfer.set-row.commodity-not-exist', [
                        'barcode' => $row['barCode']
                    ]));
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
                "异步导入异常信息 {$message}，trace：" . str_limit($traceText, 1000),
                Feishu::LEVEL_WARN
            );
            Helper::writeLog('async_excel_writer_log', $message);
            DB::rollBack();
            throw new Exception(Helper::trans("exceptions.common.message", [
                'message' => $e->getMessage()
            ]));
        }
    }
}
