<?php

namespace App\Http\Controllers\Home;

use App\Commodity;
use App\Exceptions\LogicException;
use App\Helper;
use App\Models\WarehouseShippingChannel;
use App\OrderAddress;
use App\ShippingChannel;
use App\ShippingOrderInterface;
use App\Warehouse;
use Auth;
use Illuminate\Http\Request;

class ShippingChargeCalculateController extends BaseController
{
    public function index()
    {
        return $this->response();
    }

    public function store(Request $request)
    {
        $this->validate($request, [
            'country_code' => 'required',
            'postal_code' => 'required',
            'state' => 'required',
            'weight' => 'required',
            'width' => 'required',
            'length' => 'required',
            'height' => 'required',
        ]);

        $countryCode = $request->input('country_code');
        $postalCode = $request->input('postal_code');
        $weight = $request->input('weight');
        $length = $request->input('length');
        $height = $request->input('height');
        $width = $request->input('width');
        $state = $request->input('state');
        $warehouseId = $request->inputValueEmptyDefault('warehouse_id', Commodity::currentWarehouse());
        /** @var Warehouse $warehouse */
        $warehouse = Warehouse::query()->find($warehouseId);
        $warehouseCountry = $warehouse->country;

        list($length, $width, $height) = Helper::fixAllDimensions($length, $width, $height, 'shipping-charge-calc');

        $channels = ShippingChannel::all(
            Auth::user()->id,
            $warehouseId
        )->filter(function (ShippingChannel $channel) {
            /** @var ShippingChannel $channel */
            // 去掉渠道显性判断 PAC_SS 10. 是否用户自定义渠道 否
            return $channel->getAttribute('disabled') != 'true' && !$channel->isUserDefined();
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
                return $channel->getAttribute('domestic_channel', false) || !$channel->getAttribute('international_channel', false);
            });
        } else {
            $channels = $channels->filter(function (ShippingChannel $channel) {
                return $channel->getAttribute('international_channel', false);
            });
        }
         */

        $res = [];

        foreach ($channels as $channel) {
            $price = null;
            $channelName = $channel->getAttribute('key');
            $weight = $channel->getMaxInWeightAndVolumeWeight($weight, $length, $width, $height);
            $errors = $channel->available($weight, $length, $width, $height);

            if (count($errors) > 0) {
                $res[] = [
                    'name' => $channelName,
                    'ename' => $channel->getAttribute('name'),
                    'price' => $price,
                    'errors' => $errors
                ];
                continue;
            }

            $adapter = new EmptyOrderAdapter(
                $weight,
                $width,
                $height,
                $length,
                $postalCode,
                $countryCode,
                $state,
                $channel,
                $warehouseId
            );

            try {
                $price = $channel->getShippingPrice($adapter);
                $errors = [];
            } catch (LogicException $e) {
                $price = null;
                $errors = [$e->getMessage()];
            }

            $serviceChargeRate = $channel->getAttribute('service_charge_rate', 0);

            if ($serviceChargeRate && $price) {
                $price += round($price * $serviceChargeRate, 2);
            }

            $res[] = [
                'name' => $channelName,
                'ename' => $channel->getAttribute('name'),
                'price' => $price,
                'errors' => $errors
            ];
        }

        return $this->response($res);
    }

    /**
     * @param ShippingChannel $channel
     * @param $postalCode
     * @return mixed|null
     * @throws LogicException
     * @deprecated
     */
    protected function getShippingZone(ShippingChannel $channel, $postalCode)
    {
        Helper::deprecatedLog('ShippingChargeCalculateController.getShippingZone');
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
    public $warehouseId;
    public $total_volume;
    public function __construct($weight, $width, $height, $length, $postalCode, $countryCode, $state, $channel, $warehouseId)
    {
        $this->weight = $weight;
        $this->width = $width;
        $this->height = $height;
        $this->length = $length;
        $this->total_volume = $height * $width * $length;
        $this->postalCode = $postalCode;
        $this->channel = $channel;

        $this->orderId = 'faker id';
        $this->state = $state;
        $this->countryCode = $countryCode;
        $this->user_id = 'fakes user id';
        $this->warehouseId = $warehouseId;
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
        return 1;
    }

    public function getWarehouseId()
    {
        return $this->warehouseId ?? 1;
    }

    public function getBillThirdParty()
    {
        return [];
    }

    public function getOrderType()
    {
        return null;
    }

    public function getOrderId()
    {
        return $this->orderId;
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
