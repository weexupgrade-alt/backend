<?php

namespace App\Services\ExcelReader;

use App\BulkCommodity;
use App\BulkOutboundOrder;
use App\BulkOutboundOrderDelivery;
use App\BulkOutboundOrderDeliveryItem;
use App\Commodity;
use App\Exceptions\LogicException;
use App\Helper;
use App\Models\BulkOutboundOrderDeliveryItemNewBarcode;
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

class BulkOutboundOrderTransferReader implements WithColumnLimit, ToCollection, WithHeadingRow
{
    private $rowsCount = 0;
    private $userId;
    private $excelReader;
    private $dataRedis;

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

    public function __construct($userId)
    {
        $this->userId = $userId;
        $this->excelReader = BulkOutboundOrderTransferExcelReader::class;
        $this->dataRedis = new class {
            public array $list;
            public int $user_id;
            public int $id;
        };
        HeadingRowFormatter::extend('custom', function ($value) {
            return $this->map[$value] ?? null;
        });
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

    public function collection(Collection $collection)
    {
        // 构造订单数据
        $ordersData = [];
        foreach ($collection as $k => $v) {
            if ($k == 0 && empty($v['shipto|country'])) {
                throw new LogicException("Line: 2 收件国家必须填写");
            }
            if ($v['shipto|country']) {
                $ordersData[] = [
                    'warehouse_id'          => $v['warehouse_id'],
                    'shipto|company_name'   => $v['shipto|company_name'],
                    'warehouse_code'        => $v['warehouse_code'],
                    'third_part_order_id'   => $v['third_part_order_id'],
                    'shipto|street1'        => $v['shipto|street1'],
                    'shipto|street2'        => $v['shipto|street2'],
                    'shipto|country'        => $v['shipto|country'],
                    'shipto|state'          => $v['shipto|state'],
                    'shipto|city'           => $v['shipto|city'],
                    'shipto|postal_code'    => $v['shipto|postal_code'],
                    'reference_1'           => $v['reference_1'],
                ];
            }

            if ($v['barCode']) {
                $ordersData[\array_key_last($ordersData)]['commodities'][] = [
                    'barCode'       => $v['barCode'],
                    'count'         => $v['count'],
                    'newBarCodes'    => $v['newBarCodes'],
                ];
            }
        }
        foreach ($ordersData as $orderData) {
            ++$this->rowsCount;
            $this->inspectOrder($orderData);
        }
    }
    /**
     * User: Yan
     * DateTime: 2024/9/30
     * @param array $orderData
     * @return void
     * @throws LogicException
     * 校验数据
     */
    private function inspectOrder(array $orderData)
    {
        // 构造订单
        $modelName = $this->newOrder();
        $order = new $modelName();
        $warehouse = Warehouse::byCode($orderData['warehouse_id']);
        if (!$warehouse) {
            throw new LogicException("代码为「" . $orderData['warehouse_id'] . "」的仓库不存在, 请检查后重新上传");
        }
        $order->warehouse_id = $warehouse->id;
        $order->user_id = \auth()->id();
        $order->order_type = BulkOutboundOrder::TYPE_TRANSFER;

        // 美国邮编必须为纯数字
        if ($orderData['shipto|country'] == 'US' && !empty($orderData['shipto|postal_code'])) {
            $postalCode = $orderData['shipto|postal_code'];
            $regex = preg_match_all('/\d+/', $postalCode, $match);
            if ($regex === 0 || $regex === false || $postalCode != implode('', $match[0])) {
                throw new LogicException("Postal code in US must be number.");
            }
        }

        foreach ($orderData['commodities'] as $row) {
            $commodity = $this->commodityQuery()
                ->where('barCode', $row['barCode'])
                ->where('user_id', \auth()->id())
                ->first();

            if (!$commodity) {
                DB::rollBack();
                throw new LogicException("条码为「" . $row['barCode'] . "」的产品不存在, 请检查后重新上传");
            }

            if ('enabled' != $commodity->state) {
                DB::rollBack();
                throw new LogicException("条码为「" . $row['barCode'] . "」的产品已禁用, 请检查后重新上传");
            }

            $itemCount = intval($row['count']);
            if ($itemCount < 1) {
                DB::rollBack();
                throw new LogicException("条码为「" . $row['barCode'] . "」的数量无效, 请检查后重新上传");
            }

            // 校验多条码是按照 条码*数量，多条码之前按照逗号来区分的
            $newBarCodeDatas = [];
            if (isset($row['newBarCodes'])) {
                $newBarCodes = explode(',', $row['newBarCodes']);
                foreach ($newBarCodes as $newBarCode) {
                    $newBarCode = trim($newBarCode);
                    $newBarCodeData = explode('*', $newBarCode);
                    if (count($newBarCodeData) != 2 || !is_numeric($newBarCodeData[1])) {
                        DB::rollBack();
                        throw new LogicException("条码为「" . $row['barCode'] . "」的新条码无效, 格式为【条码*数量,多条码用英文逗号区分】，请参考模板重新上传");
                    }
                    $newBarCodeDatas [] = [
                        'new_barcode' => $newBarCodeData[0],
                        'count' => $newBarCodeData[1],
                    ];
                }
            }

            // 校验新条码数量需要和商品数量一致
            $newBarCodeCount = array_sum(array_column($newBarCodeDatas, 'count'));
            if (isset($row['newBarCodes']) && $newBarCodeCount != $itemCount) {
                DB::rollBack();
                throw new LogicException("条码为「" . $row['barCode'] . "」的新条码数量和商品数量不一致, 请检查后重新上传");
            }
        }
    }
    public function newOrder()
    {
        return BulkOutboundOrder::class;
    }

    public function commodityQuery()
    {
        return Commodity::query();
    }

    public function getRowCount(): int
    {
        return $this->rowsCount;
    }
    /**
     * User: Yan
     * DateTime: 2024/9/3
     * @param Collection $collection
     * @return array
     * 构造分组
     */
    public function structureData(Collection $collection): array
    {
        // 构造订单数据
        $ordersData = [];
        foreach ($collection as $k => $v) {
            if ($v['shipto|country']) {
                $ordersData[] = [
                    'warehouse_id'        => $v['warehouse_id'],
                    'shipto|company_name' => $v['shipto|company_name'],
                    'warehouse_code'      => $v['warehouse_code'],
                    'third_part_order_id' => $v['third_part_order_id'],
                    'shipto|street1'      => $v['shipto|street1'],
                    'shipto|street2'      => $v['shipto|street2'],
                    'shipto|country'      => $v['shipto|country'],
                    'shipto|state'        => $v['shipto|state'],
                    'shipto|city'         => $v['shipto|city'],
                    'shipto|postal_code'  => $v['shipto|postal_code'],
                    'reference_1'         => $v['reference_1'],
                    'identifier'          => (int)$k + 2,
                ];
            }

            if ($v['barCode']) {
                $ordersData[\array_key_last($ordersData)]['commodities'][] = [
                    'barCode'     => $v['barCode'],
                    'count'       => $v['count'],
                    'newBarCodes' => $v['newBarCodes'],
                ];
            }
        }
        return $ordersData;
    }
    /**
     * @throws Exception
     */
    public function getCollection($file): array
    {
        try {
            $sheetsReader = new MutipleSheetReader($this);
            Excel::import($sheetsReader, $file);
            $count = $this->getRowCount();
            $this->dataRedis->list = $this->structureData(Excel::toCollection($sheetsReader, $file)['实际填写上传页']);
            $arrOrderNo = array_column($this->dataRedis->list, 'identifier');
            /** @psalm-suppress NoInterfaceProperties */
            $taskHash = [
                'type'    => $this->excelReader::TYPE,
                'user_id' => $this->userId,
            ];
            $makeData = $this->excelReader::makeNew(
                $arrOrderNo,
                Auth::user(),
                [
                    $taskHash,
                    'concurrency' => $this->excelReader::$concurrency
                ],
                date('Y-m-d H:i:s', time())
            );
            $this->dataRedis->id = $makeData->getModelId();
            $this->dataRedis->user_id = $this->userId;
            $res = (new AsyncTaskService())
                ->redisLPush($this->excelReader::TYPE, $this->dataRedis);
            return [
                'res'       => $res,
                'taskCount' => $count,
                'taskName'  => $this->excelReader::$name,
                'id'        => $this->dataRedis->id
            ];
        } catch (Exception $e) {
            throw new Exception($e->getMessage());
        }
    }

    /**
     * User: Yan
     * DateTime: 2024/9/30
     * @param array $orderData
     * @param int $userId
     * @param int $id
     * @return bool
     * @throws Exception
     */
    public function setRow(array $orderData, int $userId, int $id): bool
    {
        try {
            DB::beginTransaction();

            $modelName = $this->newOrder();
            $order = new $modelName();
            $warehouse = Warehouse::byCode($orderData['warehouse_id']);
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
            $delivery = new BulkOutboundOrderDelivery($deliveryData);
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
                // 校验多条码是按照 条码*数量，多条码之前按照逗号来区分的
                $newBarCodeDatas = [];
                if (isset($row['newBarCodes'])) {
                    $newBarCodes = explode(',', $row['newBarCodes']);
                    foreach ($newBarCodes as $newBarCode) {
                        $newBarCode = trim($newBarCode);
                        $newBarCodeData = explode('*', $newBarCode);
                        $newBarCodeDatas [] = [
                            'new_barcode' => $newBarCodeData[0],
                            'count' => $newBarCodeData[1],
                        ];
                    }
                }
                $deliveryItem = new BulkOutboundOrderDeliveryItem([
                    'commodity_id' => $commodity->id,
                    'count' => $row['count'],
                ]);
                /** @psalm-suppress InvalidArgument */
                $delivery->items()->save($deliveryItem);

                // 保存新条码
                foreach ($newBarCodeDatas as $newBarcode) {
                    $deliveryItem->newBarcodes()->save(new BulkOutboundOrderDeliveryItemNewBarcode([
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
