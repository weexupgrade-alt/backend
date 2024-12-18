<?php

namespace App\Services\ExcelReader;

use App\BulkOutboundOrder;
use App\Commodity;
use App\Exceptions\LogicException;
use App\Helper;
use App\Models\OutboundOrderDeliveryItemNewBarcode;
use App\OrderAddress;
use App\OutboundOrderDelivery;
use App\OutboundOrderDeliveryItem;
use App\Warehouse;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Maatwebsite\Excel\Concerns\ToCollection;
use Maatwebsite\Excel\Concerns\WithColumnLimit;
use Maatwebsite\Excel\Concerns\WithHeadingRow;
use Maatwebsite\Excel\Imports\HeadingRowFormatter;

/**
 * @deprecated  vc类型的出库单已经没有了。观察一段时间后作废
 */
class BulkOutboundOrderVcReader implements WithColumnLimit, ToCollection, WithHeadingRow
{
    private $rowsCount = 0;

    public function __construct()
    {
        Helper::deprecatedLog('BulkOutboundOrderVcReader');
        HeadingRowFormatter::extend('custom', function ($value) {
            $map = [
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

            return $map[$value] ?? null;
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
        foreach ($collection as $v) {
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

        DB::beginTransaction();
        foreach ($ordersData as $orderData) {
            ++$this->rowsCount;
            $this->createOrder($orderData);
        }
        DB::commit();
    }

    private function createOrder(array $orderData)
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
        $order->order_type = BulkOutboundOrder::TYPE_VC;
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

            $deliveryItem = new OutboundOrderDeliveryItem([
                'commodity_id' => $commodity->id,
                'count' => $row['count'],
            ]);
            /** @psalm-suppress InvalidArgument */
            $delivery->items()->save($deliveryItem);

            // 保存新条码
            foreach ($newBarCodeDatas as $newBarcode) {
                $deliveryItem->newBarcodes()->save(new OutboundOrderDeliveryItemNewBarcode([
                    'new_barcode' => $newBarcode['new_barcode'],
                    'count' => $newBarcode['count'],
                ]));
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
}
