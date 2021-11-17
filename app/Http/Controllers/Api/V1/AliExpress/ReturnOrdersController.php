<?php

namespace App\Http\Controllers\Api\V1\AliExpress;

use App\Commodity;
use App\Exceptions\ChargeException;
use App\Exceptions\InventoryException;
use App\Exceptions\LogicException;
use App\Helper;
use App\Http\Controllers\Api\V1\ApiController;
use App\OrderAddress;
use App\OrderItem;
use App\ReturnOrder;
use Auth;
use Exception;
use Illuminate\Http\Request;

class ReturnOrdersController extends ApiController
{
    public function store(Request $request)
    {
        $shipperName     = $request->input('shipperName');
        $shipperProvince = $request->input('shipperProvince');
        $shipperCity     = $request->input('shipperCity');
        $shipperStreet   = $request->input('shipperStreet');
        $shipperPhone    = $request->input('shipperPhone');
        $shipperPostcode = $request->input('shipperPostcode');
        $country         = $request->input('country');

        $taskNo               = $request->input('taskNo'); // ref_no
        $locationID           = $request->input('locationID'); // IL1
        $logisticsCompanyCode = $request->input('logisticsCompanyCode'); // FedEx
        $logisticsMode        = $request->input('logisticsMode'); // remark

        $data = compact(
            'shipperName',
            'shipperProvince',
            'shipperCity',
            'shipperStreet',
            'shipperPhone',
            'shipperPostcode',
            'country',
            'taskNo',
            'locationID',
            'logisticsCompanyCode',
            'logisticsMode'
        );

        $aliUser = ['82528'];
        if (Helper::isStaging()) {
            $aliUser[] = '81115';
        }
        if (!in_array(Auth::user()->id, $aliUser)) {
            throw new LogicException('非法用户,禁止访问');
        }

        if (!isset($data['logisticsCompanyCode']) || !in_array($data['logisticsCompanyCode'], ['FedEx', 'UPS'])) {
            throw new LogicException('渠道不可用，仅支持FedEx或UPS');
        }

        if ($data['logisticsCompanyCode'] == 'FedEx') {
            $data['shipping_channel_key'] = 'FedEx';
        } elseif ($data['logisticsCompanyCode'] == 'UPS') {
            $data['shipping_channel_key'] = 'UPS_Grd';
        }

        if (!isset($data['locationID']) || $data['locationID'] != 'IL1') {
            throw new LogicException('仓库不可用，仅支持IL1');
        } else {
            $data['warehouse_id'] = 1;
        }

        if (!isset($data['logisticsMode']) || $data['logisticsMode'] != 'REAL_WAYBILL_NO') {
            throw new LogicException('物流模式不可用，仅支持REAL_WAYBILL_NO');
        }

        $res = [
            'status'    => 'SUCCESS',
            'content'   => [
                'documentNo'  => '',
                'documentUrl' => '',
//                'secretKey'   => '',
                'extendInfo'  => [
                    'orderId' => '',
                ],
            ],
            'failCode'  => '',
            'failCause' => '',
        ];

        $order = ReturnOrder::where('user_id', Auth::user()->id)->where('ref_no', $data['taskNo'])->first();
        if ($order) {
            $res['content']['documentNo']            = $order->tracking_no;
            $res['content']['documentUrl']           = $order->label_image_url;
            $res['content']['extendInfo']['orderId'] = $order->orderId;

            return response()->json($res, 200);
        }

        try {
            \DB::transaction(function () use ($data, &$res) {
                $order          = new ReturnOrder(
                    [
                        'ref_no'               => $data['taskNo'],
                        'shipping_channel_key' => $data['shipping_channel_key'],
                        'remark'               => $data['logisticsMode'],
                        'warehouse_id'         => $data['warehouse_id'],
                        'source'               => ReturnOrder::SOURCE_ALI,
                    ]
                );
                $order->user_id = Auth::user()->id;
                $order->save();

                $address = new OrderAddress(
                    [
                        'country'      => $data['country'],
                        'contact_name' => $data['shipperName'],
                        'phone'        => $data['shipperPhone'],
                        'state'        => $data['shipperProvince'],
                        'city'         => $data['shipperCity'],
                        'street1'      => $data['shipperStreet'],
                        'postal_code'  => $data['shipperPostcode'],
                    ]
                );
                $order->shipFrom()->save($address);

                $commodity = \Auth::user()->commodities->first();
                if (!$commodity) {
                    $commodity = Commodity::create(
                        [
                            'SKU'                => 'ALIEXPRESS-' . Auth::user()->id,
                            'declareEnglishName' => 'ALIEXPRESS-SKU',
                            'declareChineseName' => 'ALIEXPRESS-SKU',
                            'declareValue'       => 1,
                            'weight'             => 1,
                            'length'             => 2.54,
                            'height'             => 2.54,
                            'width'              => 2.54,
                            'user_id'            => Auth::user()->id,
                        ]
                    );
                }

                $orderItem               = new OrderItem();
                $orderItem->commodity_id = $commodity->id;
                $orderItem->count        = 1;

                $order->items()->save($orderItem);

                $order->runEvent('confirm');

                $res['content']['documentNo']            = $order->tracking_no;
                $res['content']['documentUrl']           = $order->label_image_url;
                $res['content']['extendInfo']['orderId'] = $order->orderId;
            });
        } catch (LogicException | InventoryException | ChargeException $exception) {
            $res['status']   = 'FAIL';
            $res['failCode'] = $exception->getCode();
            $res['failCode'] = $exception->getMessage();
        } catch (Exception $exception) {
            $res['status']   = 'FAIL';
            $res['failCode'] = $exception->getCode();
            $res['failCode'] = 'Server Error';
        } finally {
            if (isset($exception)) {
                Helper::WriteLog(
                    'zipto_api_ali_error',
                    json_encode(
                        [
                            'message' => $exception->getMessage(),
                            'file'    => $exception->getFile(),
                            'line'    => $exception->getLine(),
                            'trace'   => $exception->getTraceAsString(),
                        ]
                    )
                );
            }
        }

        return response()->json($res, 200);
    }
}
