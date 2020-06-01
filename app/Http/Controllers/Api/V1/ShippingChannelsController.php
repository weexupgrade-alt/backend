<?php

namespace App\Http\Controllers\Api\V1;

use App\Exceptions\LogicException;
use App\OrderAddress;
use App\ShippingChannel;
use App\ShippingOrderInterface;
use App\WeightConverter;
use App\User;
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

        if (!$erpName) {
            return response()->json(['message' => 'ERP名称必须填写'], 400);
        }

        if (!User::isERPSupported($erpName)) {
            return response()->json(['message' => '不支持的ERP, 请联系客服'], 400);
        }

        $channels = ShippingChannel::all()->filter(function (ShippingChannel $channel) {
            return $channel->getAttribute('disabled') != 'true';
        });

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


    public function ShippingChargeCalculate(Request $request)
    {
        $countryCode = $request->json('country_code');
        $postalCode  = $request->json('postal_code');
        $weight      = $request->json('weight');
        $length      = $request->json('length');
        $height      = $request->json('height');
        $width       = $request->json('width');
        $state       = $request->json('state');

        if (!$countryCode) {
            throw new LogicException('未填写国家代码');
        }

        $countries = config('countries');
        if (!isset($countries[$countryCode])) {
            throw new LogicException('国家代码不正确，请输入两位国家代码');
        }

        if (!isset($postalCode)) {
            throw new LogicException('未填写目的地邮编');
        }

        if (!isset($state)) {
            throw new LogicException('未填目的地州');
        }

        if (!isset($weight)) {
            throw new LogicException('未填写重量');
        }

        if (!isset($length)) {
            throw new LogicException('未填写长度');
        }

        if (!isset($width)) {
            throw new LogicException('未填写宽');
        }

        if (!isset($height)) {
            throw new LogicException('未填写高');
        }

        $channels = ShippingChannel::all()->filter(function (ShippingChannel $channel) {
            return $channel->getAttribute('disabled') != 'true';
        })->filter(function (ShippingChannel $channel) {
            return $channel->getAttribute('key') !== 'PAC_SS';
        });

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
                    'errors' => '不适用'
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

                //重量单位转换
                $price_table_unit = $channel->getAttribute('price_table_weight_unit', 'oz');
                $shippingWeight   = (new WeightConverter($weight, 'g'))->getWeightInUnit($price_table_unit);

                if (is_null($zone)) {
                    if ($channel->isSetPriceTable() && !$channel->isSetZoneTable()) {
                        $adapter =
                            new EmptyOrderAdapter($weight, $width, $height, $length, $postalCode, $countryCode, $state, $channel);

                        $price = $channel->getShippingPrice($adapter);
                    }
                } else {
                    if ($channel->getAttribute('key') == 'UPS_Grd') {
                        $adapter =
                            new EmptyOrderAdapter($weight, $width, $height, $length, $postalCode, $countryCode, $state, $channel);
                        $api     = $channel->getApiClassInstance($adapter);
                        $api->setValidationLevel('nonvalidate');

                        try {
                            $price = $api->getCharge();
                        } catch (LogicException $e) {
                            throw new LogicException($e->getMessage());
                        }
                    } else {
                        //$price = $channel->getZoneShippingPrice($zone, $shippingWeight);
                        $adapter =
                            new EmptyOrderAdapter($weight, $width, $height, $length, $postalCode, $countryCode, $state, $channel);
                        $price   = $channel->getShippingPrice($adapter);
                    }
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

class EmptyOrderAdapter implements ShippingOrderInterface
{
    public $weight;
    public $width;
    public $height;
    public $length;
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

    public function __construct($weight, $width, $height, $length, $postalCode, $countryCode, $state, $channel)
    {
        $this->weight = $weight;
        $this->width = $width;
        $this->height = $height;
        $this->length = $length;
        $this->postalCode = $postalCode;
        $this->channel = $channel;

        $this->orderId = 'faker id';
        $this->state = $state;
        $this->countryCode = $countryCode;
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

    public function calcVolume()
    {
        return 1;
    }
}
