<?php

/**
 * Created by PhpStorm.
 * User: renyuan
 * Date: 14/05/2017
 * Time: 14:35
 */

namespace App\Http\Controllers\Api\V1\Chukouyi;

use App\Exceptions\LogicException;
use App\Helper;
use App\Http\Controllers\Api\V1\ApiController;
use App\OrderAddress;
use App\OrderItem;
use App\ShippingChannel;
use DB;
use App\OutboundOrder;
use Auth;
use Illuminate\Http\Request;

class OutboundOrdersController extends ApiController
{
    /**
     * 出口易创建出库订单
     * @param Request $request
     *
     * @return \Illuminate\Http\JsonResponse
     * @throws LogicException
     */
    public function createOutBoundOrder(Request $request)
    {
        $shipment = $request->json('Shipment');
        $items = $request->json('Packs');

        $shippingChannel = ShippingChannel::get($shipment['Rule']);

        if ($shippingChannel->getAttribute('disabled') == 'true') {
            return response()->json(['message' => '渠道不可用 请选择其他渠道'], 400);
        }

        if (!$shippingChannel->canUseChannel("outbound_order", \Auth::user()->id)) {
            throw new LogicException($shipment['Rule'] . '渠道不可用 请选择其他渠道');
        }

        $orderData['shipping_channel_key'] = $shipment['Rule'];

        if (!isset($shipment['To'])) {
            throw new LogicException('未填写收件人信息');
        }

        $shipTo = $shipment['To'];
        if (!isset($shipTo['Name'])) {
            throw new LogicException('未填写收件人名称');
        }

        if (!isset($shipTo['Address']['Country']['Code'])) {
            throw new LogicException('未填写收件人国家');
        }

        $countries = config('countries');
        if (!isset($countries[$shipTo['Address']['Country']['Code']])) {
            throw new LogicException(__("exceptions.country-code-error"));
        }

        if (!isset($shipTo['Address']['City'])) {
            throw new LogicException('未填写收件人城市');
        }

        if (!isset($shipTo['Address']['Province'])) {
            throw new LogicException('未填写收件人州');
        }

        if (!isset($shipTo['Address']['Street1'])) {
            throw new LogicException('未填写收件人地址1');
        }

        if (!isset($shipTo['Address']['Postcode'])) {
            throw new LogicException('未填写收件人邮编');
        }

        $addressData = [
            'contact_name' => $shipTo['Name'],
            'phone' => $shipTo['Phone'],
            'country' => $shipTo['Address']['Country']['Code'],
            'state' => $shipTo['Address']['Province'],
            'city' => $shipTo['Address']['City'],
            'street1' => $shipTo['Address']['Street1'],
            'street2' => $shipTo['Address']['Street2'],
            'postal_code' => $shipTo['Address']['Postcode'],
        ];

        if (!$items) {
            throw new LogicException('未填写订单货物信息');
        }

        $res = null;
        $items = $items[0];


        DB::transaction(function () use ($orderData, $items, $addressData, &$res) {
            try {
                $order = new OutboundOrder($orderData);
                $order->user_id = Auth::user()->id;
                $order->save();

                $address = new OrderAddress($addressData);
                $order->shipTo()->save($address);

                foreach ($items['Contents'] as $item) {
                    if (!isset($item['Sku']['Number'])) {
                        throw new LogicException('请填写商品SKU');
                    }

                    $sku = $item['Sku']['Number'];

                    $commodity = Auth::user()->commodities->where('SKU', $sku)->first();

                    if (is_null($commodity)) {
                        throw new LogicException('SKU为 ' . $sku . ' 的商品不存在 请核对');
                    }

                    if (!isset($item['Quantity'])) {
                        throw new LogicException('请填写商品数量');
                    }

                    $count = $item['Quantity'];

                    if ($count < 1) {
                        throw new LogicException('商品数量必须大于0');
                    }

                    $orderItem               = new OrderItem();
                    $orderItem->commodity_id = $commodity->id;
                    $orderItem->count        = $count;
                    $order->items()->save($orderItem);
                }

                $order->runEvent('confirm');
                $res = ["orderId" => $order->orderId, 'lable_image_url' => $order->label_image_url];
            } catch (\Exception $ex) {
                Helper::custom_logs('chukouyi_error', "出库请求失败:" . $ex->getMessage());
                throw new LogicException("操作失败");
            }
        });

        return response()->json($res, 200);
    }


    /**
     * 出口易取消订单
     * @param Request $request
     * @param         $orderId
     *
     * @return \Illuminate\Http\JsonResponse
     * @throws LogicException
     */
    public function cancleOrder(Request $request, $orderId)
    {
        $order = OutboundOrder::where('orderId', $orderId)->first();

        if (!$order) {
            throw new LogicException("订单不存在");
        }

        try {
            $order->delete();
            return response()->json(['message' => '订单已取消'], 200);
        } catch (\Exception $exception) {
            Helper::custom_logs('chukouyi_error', "取消订单:" . $exception->getMessage());
            throw new LogicException("操作失败");
        }
    }
}
