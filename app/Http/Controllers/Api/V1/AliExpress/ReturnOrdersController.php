<?php

namespace App\Http\Controllers\Api\V1\AliExpress;

use App\Commodity;
use App\Exceptions\LogicException;
use App\Http\Controllers\Api\V1\ApiController;
use App\OrderAddress;
use App\OrderItem;
use App\ReturnOrder;
use Illuminate\Http\Request;

class ReturnOrdersController extends ApiController
{
    public function store(Request $request)
    {
        $data = $request->only([
            'shipperName',
            'shipperProvince',
            'shipperCity',
            'shipperStreet',
            'shipperPhone',
            'shipperPostcode',
            'country',

            'taskNo', // ref_no
            'locationID', // IL1
            'logisticsCompanyCode', // FedEx
            'logisticsMode', // remark
        ]);

        if (!isset($data['logisticsCompanyCode']) || $data['logisticsCompanyCode'] != 'FedEx') {
            throw new LogicException('渠道不可用，仅支持FedEx');
        } else {
            $data['shipping_channel_key'] = 'FedEx';
        }

        if (!isset($data['locationID']) || $data['locationID'] != 'IL1') {
            throw new LogicException('仓库不可用，仅支持IL1');
        } else {
            $data['warehouse_id'] = 1;
        }

        if (!isset($data['logisticsMode']) || $data['logisticsMode'] != 'REAL_WAYBILL_NO') {
            throw new LogicException('物流模式不可用，仅支持REAL_WAYBILL_NO');
        }

        try {
            $res = null;

            \DB::transaction(function () use ($data, &$res) {
                $order = new ReturnOrder([
                    'ref_no' => $data['taskNo'],
                    'shipping_channel_key' => $data['shipping_channel_key'],
                    'remark' => $data['logisticsMode'],
                    'warehouse_id' => $data['warehouse_id'],
                ]);
                $order->user_id = \Auth::user()->id;
                $order->save();

                $address = new OrderAddress([
                    'country' => $data['country'],
                    'contact_name' => $data['shipperName'],
                    'phone' => $data['shipperPhone'],
                    'state' => $data['shipperProvince'],
                    'city' => $data['shipperCity'],
                    'street1' => $data['shipperStreet'],
                    'postal_code' => $data['shipperPostcode']
                ]);
                $order->shipFrom()->save($address);

                $commodity = \Auth::user()->commodities->first();
                if (!$commodity) {
                    $commodity = Commodity::create([
                        'SKU' => 'ALIEXPRESS-' . \Auth::user()->id,
                        'declareEnglishName' => 'ALIEXPRESS-SKU',
                        'declareChineseName' => 'ALIEXPRESS-SKU',
                        'declareValue' => 1,
                        'weight' => 1,
                        'length' => 2.54,
                        'height' => 2.54,
                        'width' => 2.54,
                    ]);
                }

                $orderItem = new OrderItem();
                $orderItem->commodity_id = $commodity->id;
                $orderItem->count = 1;

                $order->items()->save($orderItem);

                $order->runEvent('confirm');

                $res = [
                    'orderId' => $order->orderId,
                    'label_image_url' => $order->label_image_url,
                    'tracking_no' => $order->tracking_no,
                ];
            });
        } catch (\Exception $exception) {
            throw new LogicException('创建失败 ' . $exception->getMessage());
        }

        return response()->json($res, 200);
    }
}
