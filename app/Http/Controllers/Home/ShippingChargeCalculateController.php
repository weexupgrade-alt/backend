<?php

namespace App\Http\Controllers\Home;

use App\Exceptions\LogicException;
use App\Helper;
use App\OrderAddress;
use App\ShippingChannel;
use App\ShippingOrderInterface;
use App\WeightConverter;
use Illuminate\Broadcasting\Channel;
use Illuminate\Http\Request;
use App\Http\Controllers\Controller;
use GuzzleHttp\Promise;

class ShippingChargeCalculateController extends BaseController
{
    public function index()
    {
        return view('home.shipping-charge-calculate.index');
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

        $channels = ShippingChannel::all()->filter(function (ShippingChannel $channel) {
            return $channel->getAttribute('disabled') != 'true' && $channel->getAttribute('key') !== 'PAC_SS';
        });

        if ($countryCode == 'US') {
            $channels = $channels->filter(function (ShippingChannel $channel) {
                return $channel->getAttribute('domestic_channel', false) || !$channel->getAttribute('international_channel', false);
            });
        } else {
            $channels = $channels->filter(function (ShippingChannel $channel) {
                return $channel->getAttribute('international_channel', false);
            });
        }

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
                $channel
            );

            if ($channel->getAttribute('key') == 'UPS_Grd') {
                $adapter = new EmptyOrderAdapter($weight, $width, $height, $length, $postalCode, $countryCode, $state, $channel);
                $api = $channel->getApiClassInstance($adapter);
                $api->setValidationLevel('nonvalidate');

                try {
                    $price = $api->getCharge();
                } catch (LogicException $e) {
                    Helper::flashMessage($e->getMessage(), 'danger');
                    return back()->withInput();
                }
            } else {
                try {
                    $price = $channel->getShippingPrice($adapter);
                    $errors = [];
                } catch (LogicException $e) {
                    $price = null;
                    $errors = [$e->getMessage()];
                }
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

        return back()->withInput()->with('res', $res);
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
