<?php

namespace App\Services\Logistics;

use App\DimensionConverter;
use App\DimensionWithUnit;
use App\OutboundOrder;
use App\ShippingOrder;
use App\WeightConverter;
use Illuminate\Support\Facades\Log;
use Psr\Http\Message\ResponseInterface;
use SimpleXMLElement;

/**
 * @property OutboundOrder $order
 */
class UpsFreight extends Ups
{
    // order is typeof BulkOutboundOrderDeliveryBoxShippingAdapter
    // const API_FREIGHT_RATE_ENDPOINT = 'https://onlinetools.ups.com/rest/FreightRate';
    public const API_FREIGHT_RATE_ENDPOINT = 'https://wwwcie.ups.com/rest/FreightRate';
    public const API_FREIGHT_SHIP_ENDPOINT = 'https://onlinetools.ups.com/rest/FreightShip';
    public const ACCOUNT_ID = '21223829';

    public const FREIGHT_CLASSES = [
        50, 55, 60, 65, 70, 77.5, 85, 92.5, 100, 110, 125, 150, 175, 200, 250, 300, 400, 500
    ];

    protected function getShipper()
    {
        $fromAddress = $this->order->shipFromAddress();

        return [
            'Name' => $fromAddress->contact_name,
            'AttentionName' => $fromAddress->contact_name,
            'Address' => [
                'AddressLine' => [
                    $fromAddress->street1
                ],
                'City' => $fromAddress->city,
                'StateProvinceCode' => $fromAddress->state,
                'PostalCode' => $fromAddress->postal_code,
                'CountryCode' => $fromAddress->country ?? 'US',
            ],
            'Phone' => [
                'Number' => $fromAddress->phone
            ]
        ];
    }

    protected function getShipTo()
    {
        $shipTo = $this->order->shipToAddress();
        return [
            'Name' => $shipTo->company_name ?? 'N/A',
            'AttentionName' => $shipTo->contact_name,
            'Address' => [
                'AddressLine' => [
                    $shipTo->street1
                ],
                'City' => $shipTo->city,
                'StateProvinceCode' => $shipTo->state,
                'PostalCode' => $shipTo->postal_code,
                'CountryCode' => $shipTo->country ?? 'US'
            ],
            'Phone' => [
                'Number' => $shipTo->phone
            ]
        ];
    }

    protected function getPaymentInformation()
    {
        $payer = $this->getShipper();
        $payer["AttentionName"] = $payer["Name"] = "Pacific Asiana LLC"; // 固定写死
        $payer["ShipperNumber"] = static::ACCOUNT_ID;
        $payer["Address"]["AddressLine"] = $payer["Address"]["AddressLine"][0];

        return [
            'Payer' => $payer,
            'ShipmentBillingOption' => [
                "Code" => "40"
            ], // 固定写死
        ];
    }

    protected function getService()
    {
        return [
            'Code' => '308', // 固定写死
        ];
    }

    protected function getHandlingUnitOne()
    {
        /**
         * @psalm-suppress UndefinedMagicMethod
         */
        $meta = $this->order->shipMeta();
        $trayCount = empty($meta) ? 0 : $meta["tray_count"];

        return [
            "Quantity" => $trayCount,
            "Type" => [
                "Code" => "PLT"
            ]
        ];
    }

    protected function getCommodity()
    {
        $item = $this->order->shipItems()->sortByDesc(function ($item, $key) {
            return $item["count"];
        })->first();
        $weight = $this->orderWeight();

        /**
         * @psalm-suppress UndefinedMagicMethod
         */
        return [
            "Description" => $item->commodity->declareEnglishName,
            "Weight" => $weight,
            "NumberOfPieces" => "" . $this->order->shipBoxes()->count(), // @psalm-suppress UndefinedMagicMethod
            "PackagingType" => [
                "Code" => "BOX"
            ],
            "FreightClass" => "" . $this->getClassByWeightInLb($weight),
        ];
    }

    protected function orderWeight()
    {
        // orderWeightInLb是一个box的重量 订单总重量要乘以box的数量
        /**
         * @psalm-suppress UndefinedMagicMethod
         */
        $weight = $this->orderWeightInLb() * $this->order->shipBoxes()->count();

        return [
            'UnitOfMeasurement' => [
                'Code' => 'LBS'
            ],
            'Value' => (string) $weight,
        ];
    }

    protected function getClassByWeightInLb($weight)
    {
        $class = null;
        $volumes = 0;

        // foreach($this->order->shipBoxes() as $box) {
        //     $volumes += $box->calcVolumeLBS();
        // }

        if ($weight >= 50) {
            $class = 50;
        } elseif ($weight >= 35 && $weight < 50) {
            $class = 55;
        } elseif ($weight >= 30 && $weight < 35) {
            $class = 60;
        } elseif ($weight >= 22.5 && $weight < 30) {
            $class = 65;
        } elseif ($weight >= 15 && $weight < 22.5) {
            $class = 70;
        } elseif ($weight >= 13.5 && $weight < 15) {
            $class = 77.5;
        } elseif ($weight >= 12 && $weight < 13.5) {
            $class = 85;
        } elseif ($weight >= 10.5 && $weight < 12) {
            $class = 92.5;
        } elseif ($weight >= 9 && $weight < 10.5) {
            $class = 100;
        } elseif ($weight >= 8 && $weight < 9) {
            $class = 110;
        } elseif ($weight >= 7 && $weight < 8) {
            $class = 125;
        } elseif ($weight >= 6 && $weight < 7) {
            $class = 150;
        } elseif ($weight >= 5 && $weight < 6) {
            $class = 175;
        } elseif ($weight >= 4 && $weight < 5) {
            $class = 200;
        } elseif ($weight >= 3 && $weight < 4) {
            $class = 250;
        } elseif ($weight >= 2 && $weight < 3) {
            $class = 300;
        } elseif ($weight >= 1 && $weight < 2) {
            $class = 400;
        } elseif ($weight < 1) {
            $class = 500;
        }

        if (!$class) {
            throw new \Exception("Can't found freight class. Please check weight in lb " . $weight . " pounds.");
        }

        $index = array_search($class, static::FREIGHT_CLASSES);

        if ($index === false) {
            throw new \Exception("Can't found freight class index. Please check class " . $class);
        }

        // 重量对应的class拉高两个level

        $index = $index + 2;

        while (1) {
            if (($index + 1) > count(static::FREIGHT_CLASSES)) {
                $index--;
            } else {
                break;
            }
        }

        return static::FREIGHT_CLASSES[$index];
    }

    protected function getPickupRequest()
    {
        // 上传箱唛的时间往后4个工作日 需要转成美国时间再取周一到周五
        // 只有LTL卡车发货有
        return [
            "PickupDate" => "PickupDate",
            "AdditionalComments" => "loading hour, from 11am to 3pm"
        ];
    }

    protected function getFreightRateRequest()
    {
        return [
            'Request' => [
                'RequestOption' => 1
            ],
            'ShipFrom' => $this->getShipper(),
            'ShipperNumber' => static::ACCOUNT_ID,
            'ShipTo' => $this->getShipTo(),
            'PaymentInformation' => $this->getPaymentInformation(),
            'Service' => $this->getService(),
            'HandlingUnitOne' => $this->getHandlingUnitOne(),
            'Commodity' => $this->getCommodity(),
            'HandlingUnitWeight' => $this->orderWeight(),
        ];
    }

    public function getRatingRequest()
    {
        return [
            'UPSSecurity' => $this->getUPSSecurity(),
            'FreightRateRequest' => $this->getFreightRateRequest()
        ];
    }

    public function sendRatingRequest()
    {
        $request = $this->getRatingRequest();
        $requestJson = json_encode($request);

        $result = $this->sendPostRequest(
            static::API_FREIGHT_RATE_ENDPOINT,
            ['Content-Type' => 'application/json'],
            $requestJson
        );

        return $result;
    }
}
