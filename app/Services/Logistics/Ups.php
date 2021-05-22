<?php

namespace App\Services\Logistics;

use App\DimensionConverter;
use App\DimensionWithUnit;
use App\Exceptions\LogicException;
use App\ReturnOrder;
use App\WeightConverter;
use Illuminate\Support\Facades\Log;
use Psr\Http\Message\ResponseInterface;
use SimpleXMLElement;

class Ups extends Carrier
{
    const USERNAME = 'PacificAsiana';
    const PASSWORD = 'haose2015ABC';
    const TOKEN = '3D9313B29DA2C3D5';

    const ACCOUNT_ID = [1 => '14XF86', 2 => '585F52', 3 => '81X127', 7 => 'EF4939'];
    const MAIL_INNOVATION_SERVICE_CODES = ['M4', 'M5'];

    const API_SHIP_ENDPOINT = 'https://onlinetools.ups.com/rest/Ship';
    const API_VOID_ENDPOINT = 'https://onlinetools.ups.com/rest/Void';

    protected $billThirdParty = false;
    protected $billThirdPartyAccount = null;
    protected $billThirdPartyPostalCode = null;
    protected $validationLevel = 'validate';

    public function setBillThirdParty($key = null)
    {
        $custom = $this->order->getBillThirdParty();

        if (is_array($custom) && count($custom) == 2) {
            $this->billThirdPartyAccount = $custom['bill_third_party_account'];
            $this->billThirdPartyPostalCode = $custom['bill_third_party_postal_code'];
        } else {
            if (strtolower($key) == 'vc') {
                $this->billThirdPartyAccount = '1Y750E';
                $this->billThirdPartyPostalCode = '98109';
            } else {
                $this->billThirdPartyAccount = '14XF86';
                $this->billThirdPartyPostalCode = '60632';
            }
        }

        $this->billThirdParty = true;
    }

    public function setValidationLevel($level)
    {
        $this->validationLevel = $level;
    }

    protected function hasCN22Form()
    {
        return $this->isM5();
    }

    protected function isM5()
    {
        return $this->getServiceCode() == 'M5';
    }

    protected function isM4()
    {
        return $this->getServiceCode() == 'M4';
    }

    protected function isGrd()
    {
        return $this->getServiceCode() == '03';
    }

    protected function isMailInnovation()
    {
        return in_array($this->params['Service']['Code'], static::MAIL_INNOVATION_SERVICE_CODES);
    }

    protected function orderWeightInLb()
    {
        $orderWeight = $this->order->weight;
        return (new WeightConverter($orderWeight, 'g'))->getWeightInUnit('lb');
    }

    protected function orderWeightInOz()
    {
        $orderWeight = $this->order->weight;
        $weightOz = (new WeightConverter($orderWeight, 'g'))->getWeightInUnit('oz');

        if ($weightOz < 1) {
            $weightOz = 1;
        }

        return $weightOz;
    }

    protected function getPackingCode()
    {
        if ($this->isM4()) {
            // M4 1lb以下按照Irregulars包装方式 1lb+按照Parcel Post包装方式
            if ($this->orderWeightInLb() < 1) {
                return '62';
            } else {
                return '63';
            }
        }

        return $this->params['Packing']['Code'];
    }

    protected function getService()
    {
        return [
            'Code' => $this->params['Service']['Code']
        ];
    }

    protected function getServiceCode()
    {
        return $this->getService()['Code'];
    }

    protected function getPackage()
    {
        $orderLength = $this->order->length;
        $orderWidth = $this->order->width;
        $orderHeight = $this->order->height;

        $package = [
            'Description' => '1',
            'Packaging' => [
                'Code' => $this->getPackingCode(),
            ],
            'Dimensions' => [
                'UnitOfMeasurement' => [
                    'Code' => 'IN'
                ],
                'Length' => (string) DimensionWithUnit::dimensionInUnit($orderLength, 'in'),
                'Width' => (string) DimensionWithUnit::dimensionInUnit($orderWidth, 'in'),
                'Height' => (string) DimensionWithUnit::dimensionInUnit($orderHeight, 'in'),
            ],
            'PackageWeight' => $this->orderWeight()
        ];

        if ($this->order->references()) {
            $package['ReferenceNumber'] = [];

            foreach ($this->order->references() as $reference) {
                $package['ReferenceNumber'][] = [
                    'Value' => $reference,
                ];
            }
        }

        return $package;
    }

    protected function orderWeight()
    {
        if ($this->isM4()) {
            if ($this->orderWeightInLb() < 1) {
                return  [
                    'UnitOfMeasurement' => [
                        'Code' => 'OZS'
                    ],
                    'Weight' => (string) $this->orderWeightInOz(),
                ];
            }
        }

        return [
            'UnitOfMeasurement' => [
                'Code' => 'LBS'
            ],
            'Weight' => (string) $this->orderWeightInLb(),
        ];
    }

    protected function getUPSSecurity()
    {
        return [
            'UsernameToken' => [
                'Username' => static::USERNAME,
                'Password' => static::PASSWORD
            ],
            'ServiceAccessToken' => [
                'AccessLicenseNumber' => static::TOKEN
            ]
        ];
    }

    protected function getCN22Form()
    {
        return [
            'InternationalForms' => [
                'FormType' => '09',
                'CN22Form' => [
                    'LabelSize' => '6',
                    'PrintsPerPage' => '1',
                    'LabelPrintType' => 'gif',
                    'CN22Type' => "1", //Gift
                    'CN22Content' => [
                        'CN22ContentQuantity' => (string) $this->order->totalCommoditiesCount(),
                        'CN22ContentDescription' => 'Gift',
                        'CN22ContentWeight' => $this->orderWeight(),
                        'CN22ContentTotalValue' => (string) $this->order->itemsValue(),
                    ]
                ]
            ]
        ];
    }

    protected function getShipmentRequestPaymentInformation()
    {
        $paymentInformation = [
            'ShipmentCharge' => [
                'Type' => '01'
            ]
        ];

        if ($this->billThirdParty) {
            $paymentInformation['ShipmentCharge']['BillThirdParty'] = [
                'AccountNumber' => trim($this->billThirdPartyAccount),
                'Address' => [
                    'PostalCode' => trim($this->billThirdPartyPostalCode),
                    'CountryCode' => 'US'
                ]
            ];
        } else {
            $paymentInformation['ShipmentCharge']['BillShipper'] = [
                'AccountNumber' => static::ACCOUNT_ID[$this->order->getWarehouseId()]
            ];
        }

        return $paymentInformation;
    }

    protected function getShipper()
    {
        $fromAddress = $this->order->shipFromAddress();

        return [
            'Name' => $fromAddress->contact_name,
            'ShipperNumber' => static::ACCOUNT_ID[$this->order->getWarehouseId()],
            'AttentionName' => $fromAddress->contact_name,
            'Address' => [
                'AddressLine' => $fromAddress->street1,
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
        $shipToArray =  [
            'Name' => $shipTo->company_name ?? 'N/A',
            'AttentionName' => $shipTo->contact_name,
            'Address' => [
                'AddressLine' => [
                    $shipTo->street1,
                ],
                'City' => $shipTo->city,
                'PostalCode' => $shipTo->postal_code,
                'CountryCode' => $shipTo->country ?? 'US'
            ]
        ];

        if (isset($shipTo->street2)) {
            $shipToArray['Address']['AddressLine'][] = $shipTo->street2;
        }

        if ($this->isDomesticShipping()) {
            $shipToArray['Address']['StateProvinceCode'] = $shipTo->state;
        }

        if ($this->isInternationalShipping()) {
            $shipToArray['Phone'] = [
                'Number' => $shipTo->phone,
            ];

            if ($shipTo->street3) {
                $shipToArray['Address']['AddressLine'][] = $shipTo->street3;
            }
        }

        return $shipToArray;
    }

    protected function getShipmentParams()
    {
        $shipTo = $this->getShipTo();
        $shipFrom = $this->getShipper();

        $shipment = [
            'PaymentInformation' => $this->getShipmentRequestPaymentInformation(),
            'Shipper' => $shipFrom,
            'ShipTo' => $shipTo,
            'Service' => $this->getService(),
            'Package' => $this->getPackage(),
            'PackageID' => $this->order->orderId,
            'ShipmentRatingOptions' => [
                'NegotiatedRatesIndicator' => 'True'
            ]
        ];

        if ($this->order->getOrderType() == ReturnOrder::class) {
            $shipment['ShipFrom'] = $shipFrom;
            $shipment['ReturnService']['Code'] = '9';
            $shipment['ReturnService']['Description'] = '1';
            $shipment['ShipmentServiceOptions']['LabelDelivery'] = ['LabelLinksIndicator' => ""];
        }

        if ($this->isMailInnovation()) {
            $shipment['USPSEndorsement'] = '5';
        }

        if ($this->isInternationalShipping()) {
            $shipment['Description'] = 'Gift';
        }

        if ($this->isM5()) {
            $shipment['ShipmentServiceOptions'] = $this->getCN22Form();
        }

        return $shipment;
    }

    protected function getVoidShippingRequest($trackingNumber)
    {
        return [
            'UPSSecurity' => $this->getUPSSecurity(),
            'VoidShipmentRequest' => [
                'Request' => [
                    'TransactionReference' => [
                        'CustomerContext' => time() . 'r' . rand(1111, 9999)
                    ]
                ],

                'VoidShipment' => [
                    'ShipmentIdentificationNumber' => $trackingNumber
                ]
            ]
        ];
    }

    protected function getShipmentRequest()
    {
        return [
            'Request' => [
                'RequestOption' => $this->validationLevel
            ],
            'Shipment' => $this->getShipmentParams()
        ];
    }

    protected function getLabelRequest()
    {
        return [
            'UPSSecurity' => $this->getUPSSecurity(),
            'ShipmentRequest' => $this->getShipmentRequest()
        ];
    }

    protected function getChargeRequest()
    {
        return [
            'UPSSecurity' => $this->getUPSSecurity(),
            'ShipConfirmRequest' => $this->getShipmentRequest()
        ];
    }

    public function resolveResponse($response)
    {
        $responseArray = json_decode($response, true);

        if (isset($responseArray['Fault'])) {
            $error = $responseArray['Fault']['detail']['Errors']['ErrorDetail']['PrimaryErrorCode'];
            $code = $error['Code'];
            $message = $error['Description'];
            throw new LogicException($message . 'Code: ' . $code);
        }

        if ($this->params['Service']['Code'] == 'M4') {
            $trackingNumber = $responseArray['ShipmentResponse']['ShipmentResults']['PackageResults']['USPSPICNumber'];
        } else {
            $trackingNumber = $responseArray['ShipmentResponse']['ShipmentResults']['PackageResults']['TrackingNumber'];
        }

        $base64ImageContent = $responseArray['ShipmentResponse']['ShipmentResults']['PackageResults']['ShippingLabel']['GraphicImage'];
        $base64ImageUrl = $this->uploadBase64Image($base64ImageContent);

        if ($this->hasCN22Form()) {
            $CN22FormImageContent = $responseArray['ShipmentResponse']['ShipmentResults']['Form']['Image']['GraphicImage'];
            $CN22FormUrl = $this->uploadBase64Image($CN22FormImageContent);
            $this->order->cn22_form_url = $CN22FormUrl;
        }

        // if ($this->isGrd()) {
        //     $totalCharge = $responseArray['ShipmentResponse']['ShipmentResults']['NegotiatedRateCharges']['TotalCharge']['MonetaryValue'];
        // } else {
        $totalCharge = null;
        // }

        return [
            'labelUrl' => $base64ImageUrl,
            'trackingNumber' => $trackingNumber,
            'totalCharge' => $totalCharge
        ];
    }

    public function getLabel()
    {
        $response = $this->sendShippingRequest();

        return $this->resolveResponse($response);
    }

    public function getLabelAsync()
    {
        return $this->sendShippingRequestAsync()->then(function ($content) {
            return $this->resolveResponse($content);
        });
    }

    public function sendShippingRequest()
    {
        $request = $this->getLabelRequest();
        $requestJson = json_encode($request);

        $result = $this->sendPostRequest(
            static::API_SHIP_ENDPOINT,
            ['Content-Type' => 'application/json'],
            $requestJson
        );

        return $result;
    }

    public function sendShippingRequestAsync()
    {
        $request = $this->getLabelRequest();
        $requestJson = json_encode($request);

        return $this->sendPostRequestAsync(
            static::API_SHIP_ENDPOINT,
            ['Content-Type: application/json'],
            $requestJson
        );
    }

    public function getCharge()
    {
        $request = $this->getChargeRequest();
        $requestJson = json_encode($request);

        $response = $this->sendPostRequest(
            static::API_SHIP_ENDPOINT,
            ['Content-Type: application/json'],
            $requestJson
        );

        $responseArray = json_decode($response, true);
        if (isset($responseArray['Fault'])) {
            $error = $responseArray['Fault']['detail']['Errors']['ErrorDetail']['PrimaryErrorCode'];
            $code = $error['Code'];
            $message = $error['Description'];
            throw new LogicException($message . 'Code: ' . $code);
        }

        $totalCharge = $responseArray['ShipConfirmResponse']['ShipmentResults']['NegotiatedRateCharges']['TotalCharge']['MonetaryValue'];
        return $totalCharge;
    }

    public function getChargeAsync()
    {
        return $this->sendShipConfirmRequestAsync()->then(function ($content) {
            $responseArray = json_decode($content, true);
            if ($this->isGrd()) {
                $totalCharge = $responseArray['ShipConfirmResponse']['ShipmentResults']['NegotiatedRateCharges']['TotalCharge']['MonetaryValue'];
            } else {
                $totalCharge = null;
            }
            return $totalCharge;
        });
    }

    public function sendShipConfirmRequestAsync()
    {
        $request = $this->getChargeRequest();
        $requestJson = json_encode($request);

        return $this->sendPostRequestAsync(
            static::API_SHIP_ENDPOINT,
            ['Content-Type: application/json'],
            $requestJson
        );
    }

    /**
     * 计算渠道额外的价格
     * @param bool $withOverResults
     * @return mixed
     * @throws LogicException
     */
    public function extraPrice($withOverResults = false)
    {
        $priceList = [0];
        $weight = (new WeightConverter($this->order->itemsWeight(), 'g'))->getWeightInUnit('lb');

        $length =  DimensionWithUnit::dimensionInUnit($this->order->length, 'cm');
        $width =  DimensionWithUnit::dimensionInUnit($this->order->width, 'cm');
        $height =  DimensionWithUnit::dimensionInUnit($this->order->height, 'cm');

        $lengthArr = [$length, $width, $height];
        rsort($lengthArr);

        $calcLength = $length + ($width + $height) * 2;

        $overlength = $calcLength > 330 && $calcLength <= 419;
        $overlength2 = $calcLength > 267 && $calcLength <= 330;
        $overlengthWeight = ($overlength || $lengthArr[0] > 243) ? 90 : 0;

        $calcWeight = max($weight, $overlengthWeight);
        $overWeight = $calcWeight > 50;

        if ($overlength || $lengthArr[0] > 243) {
            $priceList[] = 105;
        }

        if ($lengthArr[0] > 121 || $lengthArr[1] > 76 || $overlength2) {
            $priceList[] = 13;
        }

        if ($overWeight) {
            $priceList[] = 16.5;
        }

        $price = max($priceList);

        if ($withOverResults) {
            return [
                "extra_price" => $price,
                "over_long_weight" => $overlengthWeight,
                "over_long" => ($overlength || $overlength2 || $lengthArr[0] > 121 || $lengthArr[1] > 76),
                "over_weight" => $overWeight,
                "meta" => [
                    'weight' => $weight,
                    'calc_weight' => $calcWeight,
                    'length' => $length,
                    'width' => $width,
                    'height' => $height,
                    'calc_length' => $calcLength,
                ],
            ];
        }

        return $price;
    }

    public function voidShipping()
    {
        // 非Ground渠道不需要void
        if (!$this->isGrd()) {
            return false;
        }

        $trackingNumber = $this->order->tracking_no;
        $request = $this->getVoidShippingRequest($trackingNumber);

        $requestJson = json_encode($request);

        $result = $this->sendPostRequest(
            static::API_VOID_ENDPOINT,
            ['Content-Type' => 'application/json'],
            $requestJson
        );

        return $result;
    }
}
