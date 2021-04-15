<?php

namespace App\Services\ExcelReader;

use App\Warehouse;
use App\BulkCommodity;
use App\ShippingChannel;
use App\OrderAddress;
use App\BulkOutboundOrder;
use App\BulkOutboundOrderDeliveryBox;
use App\BulkOutboundOrderDeliveryBoxItem;
use App\BulkOutboundOrderDelivery;
use App\BulkOutboundOrderDeliveryItem;
use LogicException;
use Maatwebsite\Excel\Row;
use Maatwebsite\Excel\Concerns\OnEachRow;
use Maatwebsite\Excel\Concerns\WithHeadingRow;
use Maatwebsite\Excel\Concerns\WithCustomValueBinder;
use Maatwebsite\Excel\Imports\HeadingRowFormatter;
use PhpOffice\PhpSpreadsheet\Cell\DefaultValueBinder;
use PhpOffice\PhpSpreadsheet\Cell\Cell;

class BulkOutboundOrderHomedepotReader extends DefaultValueBinder implements OnEachRow, WithHeadingRow, WithCustomValueBinder
{
    private $order = null;
    private $rowsCount = 0;

    public function __construct()
    {
        HeadingRowFormatter::extend('custom', function ($value) {
            $map = [
                '参考号1' => 'reference_1',
                '参考号2' => 'reference_2',
                '仓库代码' => 'warehouse_id',
                '收件人姓名' => 'shipto|contact_man',
                '收件人电话' => 'shipto|phone',
                '收件人邮箱' => 'shipto|email',
                '收件人地址1' => 'shipto|address1',
                '收件人地址2' => 'shipto|address2',
                '收件人城市' => 'shipto|city',
                '收件人州' => 'shipto|state',
                '收件人国家' => 'shipto|country',
                '收件人邮编' => 'shipto|postal_code',
                '产品条码' => 'barCode',
                '数量' => 'count',
                '渠道' => 'shipping_channel_key',
                '三方账号' => 'bill_third_party_account',
                '三方账号邮编' => 'bill_third_party_postal_code',
                '发件人姓名' => 'shipfrom|contact_man',
                '发件人电话' => 'shipfrom|phone',
            ];
            return $map[$value] ?? null;
        });
    }

    public function newOrder()
    {
        return BulkOutboundOrder::class;
    }

    public function commodityQuery()
    {
        return BulkCommodity::query();
    }

    protected function orderType()
    {
        return BulkoutboundOrder::TYPE_HOMEDEPOT;
    }

    protected function hasItems()
    {
        return true;
    }

    public function bindValue(Cell $cell, $value)
    {
        return parent::bindValue($cell, $value);
    }

    public function onRow(Row $row)
    {
        ++$this->rowsCount;

        $rowIndex = $row->getIndex();
        $row = $row->toArray();

        if (!empty($row['shipto|address1'])) {
            if (!isset($row['warehouse_id'])) {
                throw new LogicException("Line: $rowIndex 仓库编号必填，如IL1");
            }

            if (!empty($row['shipping_channel_key'])) {
                $shippingChannel = ShippingChannel::get($row['shipping_channel_key'], true);
                if (!$shippingChannel) {
                    throw new LogicException(__("exceptions.invalid-shipping-channel", ['key' => $rowIndex]));
                }
            }

            $modelName = $this->newOrder();
            $this->order = new $modelName();
            $this->order->warehouse_id = Warehouse::byCode($row['warehouse_id'])->id;
            $this->order->is_transport = false;
            $this->order->user_id = \Auth::user()->id;
            $this->order->type = $this->orderType();
            $this->order->save();

            $this->order->setBillThirdParty([
                'bill_third_party_account' => $row['bill_third_party_account'],
                'bill_third_party_postal_code' => $row['bill_third_party_postal_code'],
            ]);

            $delivery = $this->createDelivery($row);
        }

        if (!$this->hasItems()) {
            return;
        }

        if (empty($row['barCode'])) {
            throw new LogicException("Line: $rowIndex 产品条码必填");
        }

        $this->createBoxes($delivery, $row, $rowIndex);
    }

    private function createDelivery($row)
    {
        $deliveryData = [
            'shipping_channel_key' => $row['shipping_channel_key'],
            'ship_from' => [
                "contact_name" => $row['shipfrom|contact_man'],
                "phone" => $row['shipfrom|phone'],
            ],
            'reference_1' => $row['reference_1'],
            'reference_2' => $row['reference_2'],
        ];
        $delivery = new BulkOutboundOrderDelivery($deliveryData);
        $this->order->deliveries()->save($delivery);

        $addressData = [
            'street1' => $row['shipto|street1'],
            'street2' => $row['shipto|street2'] ?: null,
            'country' => $row['shipto|country'],
            'postal_code' => $row['shipto|postal_code'],
            'state' => $row['shipto|state'],
            'city' => $row['shipto|city'],
            'phone' => $row['shipto|phone'] ?: null,
            'contact_name' => $row['shipto|contact_name'],
        ];
        $deliveryAddress = new OrderAddress($addressData);
        $delivery->shipTo()->save($deliveryAddress);

        return $delivery;
    }

    private function createBoxes($delivery, $row, $rowIndex)
    {
        $commodity = $this->commodityQuery()
            ->withoutDisabled()
            ->where('barCode', $row['barCode'])
            ->where('user_id', \Auth::user()->id)
            ->first();

        if (!$commodity) {
            throw new LogicException("Line: $rowIndex barCode为「" . $row['barCode'] . "」的产品不存在, 请检查后重新上传");
        }

        $itemCount = intval($row['count']);
        if ($itemCount < 1) {
            throw new LogicException("Line: $rowIndex barCode为「" . $row['barCode'] . "」的数量无效, 请检查后重新上传");
        }

        $deliveryItem = new BulkOutboundOrderDeliveryItem([
            'commodity_id' => $commodity->id,
            'count' => $row['count']
        ]);
        $delivery->items()->save($deliveryItem);

        $newBox = new BulkOutboundOrderDeliveryBox();
        $newBox->type = 'box';
        $delivery->boxes()->save($newBox);

        $boxItem = new BulkOutboundOrderDeliveryBoxItem();
        $boxItem->commodity_id = $commodity->id;
        $boxItem->count = $row['count'];
        $newBox->items()->save($boxItem);
    }

    public function getRowCount(): int
    {
        return $this->rowsCount;
    }
}
