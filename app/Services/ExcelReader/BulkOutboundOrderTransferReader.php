<?php

namespace App\Services\ExcelReader;

use App\BulkCommodity;
use App\BulkOutboundOrder;
use App\BulkOutboundOrderDelivery;
use App\BulkOutboundOrderDeliveryItem;
use App\Exceptions\LogicException;
use App\OrderAddress;
use App\Warehouse;
use Illuminate\Support\Facades\DB;
use Maatwebsite\Excel\Concerns\WithHeadingRow;
use Maatwebsite\Excel\Imports\HeadingRowFormatter;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\ToCollection;

class BulkOutboundOrderTransferReader implements ToCollection, WithHeadingRow
{
    private $rowsCount = 0;

    public function __construct()
    {
        HeadingRowFormatter::extend('custom', function ($value) {
            $map = [
                '参考号1'   => 'reference_1',
                '仓库代码'  => 'warehouse_id',
                '收件姓名'  => 'shipto|contact_man',
                '收件电话'  => 'shipto|phone',
                '收件邮箱'  => 'shipto|email',
                '收件地址1' => 'shipto|street1',
                '收件地址2' => 'shipto|street2',
                '收件城市'  => 'shipto|city',
                '收件州'    => 'shipto|state',
                '收件国家'  => 'shipto|country',
                '收件邮编'  => 'shipto|postal_code',
                '产品条码'  => 'barCode',
                '数量'      => 'count',
                '产品新条码' => 'newBarCode',
            ];

            return $map[$value] ?? null;
        });
    }

    public function collection(Collection $rows)
    {
        // 构造订单数据
        $ordersData = [];
        foreach ($rows as $v) {
            if ($v['shipto|contact_man']) {
                $ordersData[count($ordersData)] = [
                    'reference_1'           => $v['reference_1'],
                    'warehouse_id'          => $v['warehouse_id'],
                    'shipto|contact_man'    => $v['shipto|contact_man'],
                    'shipto|phone'          => $v['shipto|phone'],
                    'shipto|street1'        => $v['shipto|street1'],
                    'shipto|street2'        => $v['shipto|street2'],
                    'shipto|city'           => $v['shipto|city'],
                    'shipto|state'          => $v['shipto|state'],
                    'shipto|country'        => $v['shipto|country'],
                    'shipto|postal_code'    => $v['shipto|postal_code'],
                ];
            } elseif ($v['barCode']) {
                $ordersData[count($ordersData) - 1]['commodities'][] = [
                    'barCode' => $v['barCode'],
                    'count' => $v['count'],
                    'newBarCode' => $v['newBarCode'],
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
        $order->type = BulkOutboundOrder::TYPE_TRANSFER;
        $order->save();

        // 构造发货单
        $deliveryData = [
            'reference_1' => $orderData['reference_1'],
        ];
        $delivery = new BulkOutboundOrderDelivery($deliveryData);
        $order->deliveries()->save($delivery);

        $addressData = [
            'street1'       => $orderData['shipto|street1'],
            'street2'       => $orderData['shipto|street2'] ?: null,
            'country'       => $orderData['shipto|country'],
            'postal_code'   => $orderData['shipto|postal_code'],
            'state'         => $orderData['shipto|state'],
            'city'          => $orderData['shipto|city'],
            'phone'         => $orderData['shipto|phone'] ?: null,
            'contact_name'  => $orderData['shipto|contact_man'],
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

            $deliveryItem = new BulkOutboundOrderDeliveryItem([
                'commodity_id' => $commodity->id,
                'count' => $row['count'],
                'new_barcode' => isset($row['newBarCode']) ? $row['newBarCode'] : null,
            ]);
            $delivery->items()->save($deliveryItem);
        }
    }

    public function newOrder()
    {
        return BulkOutboundOrder::class;
    }

    public function commodityQuery()
    {
        return BulkCommodity::query();
    }

    public function getRowCount(): int
    {
        return $this->rowsCount;
    }
}
