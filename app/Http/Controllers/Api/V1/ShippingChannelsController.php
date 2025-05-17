<?php

namespace App\Http\Controllers\Api\V1;

use App\Helper;
use App\Commodity;
use App\Exceptions\LogicException;
use App\Models\WarehouseShippingChannel;
use App\OrderAddress;
use App\OutboundOrder;
use App\ShippingChannel;
use App\ShippingOrderInterface;
use App\User;
use App\Warehouse;
use Auth;
use Illuminate\Http\Request;

class ShippingChannelsController extends ApiController
{
    /*
     * 根据渠道编号，中文名称或英文名称查询渠道信息，
     * 若不提供，则返回所有渠道信息。
     * path: /api/v1/shipping-channels{?key=ups}
     */
    public function index()
    {
        $key = request('key');
        $erpName = request('erp_name');
        $warehouseId = request('warehouse_id', Commodity::currentWarehouse());

        if (!$erpName) {
            return response()->json(['message' => Helper::trans('shipping-channels.index.erp-name-required')], 400);
        }

        if (!User::isERPSupported($erpName)) {
            return response()->json(['message' => Helper::trans('shipping-channels.index.erp-not-supported')], 400);
        }

        $userId = !Auth::user() ?: Auth::user()->id;
        $channels = ShippingChannel::all($userId, $warehouseId)
            ->filter(function (ShippingChannel $channel) {
                return $channel->getAttribute('disabled') != 'true';
            });

        // 拿取仓库绑定渠道
        $channelKeys = WarehouseShippingChannel::getWarehouseBindChannelList($warehouseId);
        // 在这里筛选仓库绑定渠道
        foreach ($channels as $k => $channel) {
            $channelKey = $channel->toArray()['key'];
            if (!in_array($channelKey, $channelKeys)) {
                unset($channels[$k]);
            }
        }

        if ($key) {
            $channels = $channels->filter(function (ShippingChannel $channel) use ($key) {
                return stristr($channel->getAttribute('key'), $key) ||
                    stristr($channel->getAttribute('chinese_name'), $key) ||
                    stristr($channel->getAttribute('name'), $key);
            })->values();
        }

        $channels = $channels->map(function (ShippingChannel $item) {
            return [
                'key' => $item->getAttribute('key'),
                'name' => $item->getAttribute('name')
            ];
        })->values()->toArray();

        return response()->json($channels);
    }

    public function shippingChargeCalculate(Request $request)
    {
        $countryCode = $request->json('country_code');
        $postalCode = $request->json('postal_code');
        $weight = $request->json('weight');
        $length = $request->json('length');
        $height = $request->json('height');
        $width = $request->json('width');
        $state = $request->json('state');
        $warehouseId = $request->json('warehouse_id', Commodity::currentWarehouse());
        /** @var Warehouse $warehouse */
        $warehouse = Warehouse::query()->find($warehouseId);
        $warehouseCountry = $warehouse->country;

        if (!$countryCode) {
            throw new LogicException(Helper::trans('shipping-channels.shipping-charge-calculate.country-code-required'));
        }

        $countries = config('countries');
        if (!isset($countries[$countryCode])) {
            throw new LogicException(Helper::trans("exceptions.country-code-error"));
        }

        if (!isset($postalCode)) {
            throw new LogicException(Helper::trans('shipping-channels.shipping-charge-calculate.postal-code-required'));
        }

        if (!isset($state)) {
            throw new LogicException(Helper::trans('shipping-channels.shipping-charge-calculate.state-required'));
        }

        if (!isset($weight)) {
            throw new LogicException(Helper::trans('shipping-channels.shipping-charge-calculate.weight-required'));
        }

        if (!isset($length)) {
            throw new LogicException(Helper::trans('shipping-channels.shipping-charge-calculate.length-required'));
        }

        if (!isset($width)) {
            throw new LogicException(Helper::trans('shipping-channels.shipping-charge-calculate.width-required'));
        }

        if (!isset($height)) {
            throw new LogicException(Helper::trans('shipping-channels.shipping-charge-calculate.height-required'));
        }

        $channels = ShippingChannel::all(
            Auth::user()->id,
            $warehouseId
        )->filter(function (ShippingChannel $channel) {
            return $channel->getAttribute('disabled') != 'true';
        })->filter(function (ShippingChannel $channel) {
            /** @var ShippingChannel $channel */
            // 去掉渠道显性判断 PAC_SS 8. 是否用户自定义渠道 否
            return !$channel->isUserDefined();
        });

        // 根据当前仓库拿取对应仓库绑定的渠道
        $channelKeys = [];
        if ($warehouseId) {
            $channelKeys = WarehouseShippingChannel::getWarehouseBindChannelList($warehouseId);
        }

        foreach ($channels as $key => $channel) {
            $config = $channel->toArray();
            if ($warehouseId && !in_array($config['key'], $channelKeys)) {
                unset($channels[$key]);
            }
        }

        // 这里判断是否拿取国际物流方式进行变动，
        // 老版判断逻辑是如果美国之外，全部认定为走国际物流
        // 新版的判断逻辑是如果当前选择的国家，和仓库国家不一致，则认定为国际物流
        //美国之外 发国际物流
        if ($countryCode != $warehouseCountry) {
            // 此为国际物流
            $channels = $channels->filter(function (ShippingChannel $channel) {
                return $channel->getAttribute('international_channel', false);
            });
        } else {
            // 此为国内物流
            $channels = $channels->filter(function (ShippingChannel $channel) {
                return $channel->getAttribute('domestic_channel', false) || !$channel->getAttribute('international_channel', false);
            });
        }

        /**
        if ($countryCode == 'US') {
            $channels = $channels->filter(function (ShippingChannel $channel) {
                return $channel->getAttribute('domestic_channel', false) ||
                    !$channel->getAttribute('international_channel', false);
            });
        } else {
            $channels = $channels->filter(function (ShippingChannel $channel) {
                return $channel->getAttribute('international_channel', false);
            });
        }
         */

        $res = [];

        foreach ($channels as $channel) {
            /* @var $channel ShippingChannel */
            $price       = null;
            $channelName = $channel->getAttribute('key');
            $weight      = $channel->getMaxInWeightAndVolumeWeight($weight, $length, $width, $height);
            $errors      = $channel->available($weight, $length, $width, $height);

            if (count($errors) > 0) {
                $res[] = [
                    'name' => $channelName,
                    'ename' => $channel->getAttribute('name'),
                    'price' => $price,
                    'errors' => Helper::trans('shipping-channels.shipping-charge-calculate.not-available')
                ];
                continue;
            }

            if ($channel->getAttribute('price')) {
                //if channel has price setting
                $price = $channel->getAttribute('price');
            } else {
                if ($countryCode != 'US') {
                    $zone = $countryCode;
                } else {
                    $zone = $this->getShippingZone($channel, $postalCode);
                }

                if (is_null($zone)) {
                    if ($channel->isSetPriceTable() && !$channel->isSetZoneTable()) {
                        $adapter = new EmptyOrderAdapter($weight, $width, $height, $length, $postalCode, $countryCode, $state, $channel);
                        $price = $channel->getShippingPrice($adapter);
                    }
                } else {
                    $adapter = new EmptyOrderAdapter($weight, $width, $height, $length, $postalCode, $countryCode, $state, $channel);
                    $price = $channel->getShippingPrice($adapter);
                }
            }

            $serviceChargeRate = $channel->getAttribute('service_charge_rate', 0);

            if ($serviceChargeRate) {
                $price += round($price * $serviceChargeRate, 2);
            }


            $res[] = [
                'name' => $channelName,
                'ename' => $channel->getAttribute('name'),
                'price' => $price,
                'errors' => ''
            ];
        }

        return response()->json($res);
    }

    protected function getShippingZone(ShippingChannel $channel, $postalCode)
    {
        if ($channel->getAttribute('zone_table')) {
            if ($channel->isInternationalChannel()) {
                //国际渠道通过国家代码获取分区
                return null;
            } else {
                //国内渠道通过邮编获取分区
                return $channel->getZoneOfPostalCode($postalCode);
            }
        } else {
            return null;
        }
    }
}

// @codingStandardsIgnoreStart
class EmptyOrderAdapter implements ShippingOrderInterface
{
    public $id = null;
    public $orderId = null;
    public $weight;
    public $width;
    public $height;
    public $length;
    public $actual_weight;
    /**
     * @var
     */
    public $countryCode;

    public $postalCode;
    /**
     * @var
     */
    public $channel;
    /**
     * @var
     */
    private $state;
    public $user_id;
    public $total_volume;

    public function __construct($weight, $width, $height, $length, $postalCode, $countryCode, $state, $channel)
    {
        $this->weight = $weight;
        $this->width = $width;
        $this->height = $height;
        $this->length = $length;
        $this->postalCode = $postalCode;
        $this->channel = $channel;
        $this->total_volume = $height * $width * $length;

        $this->state = $state;
        $this->countryCode = $countryCode;
        $this->user_id = 'fakes user id';
    }

    public function shipFromAddress()
    {
        return (object) OrderAddress::warehouse(\Auth::user());
    }

    public function shipToAddress()
    {
        $obj = (object) OrderAddress::warehouse(\Auth::user());
        $obj->postal_code = $this->postalCode;
        $obj->state = $this->state;
        $obj->country = $this->countryCode;
        return $obj;
    }

    public function getShippingChannel()
    {
        return $this->channel;
    }

    public function getShippingChannelMeta()
    {
        return [];
    }

    public function shipItems()
    {
        return [];
    }

    public function references()
    {
        return [];
    }

    public function weightG()
    {
        return $this->weight;
    }

    public function itemsWeight()
    {
        // TODO: Implement itemsWeight() method.
    }

    public function calcVolume()
    {
        return 0;
    }

    public function getWarehouseId()
    {
        return 1;
    }

    public function getBillThirdParty()
    {
        return [];
    }

    public function getOrderType()
    {
        return OutboundOrder::TYPE_OUTBOUND_ORDER;
    }

    public function getOrderId()
    {
        return 'fake-id';
    }

    public function isSigcon()
    {
        return false;
    }

    public function getWeight()
    {
        return $this->weight;
    }

    public function getLength()
    {
        return $this->length;
    }

    public function getWidth()
    {
        return $this->width;
    }

    public function getHeight()
    {
        return $this->height;
    }

    public function getActualWeight()
    {
        return $this->actual_weight;
    }

    public function totalVolume()
    {
        return $this->total_volume;
    }
}
// @codingStandardsIgnoreEnd
