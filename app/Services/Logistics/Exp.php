<?php

namespace App\Services\Logistics;

use App\Exceptions\LogicException;
use App\Helper;
use App\ShippingChannel;
use App\ShippingOrderInterface;
use App\DimensionWithUnit;
use App\WeightConverter;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\ClientException;
use Illuminate\Support\Facades\Cache;
use Qiniu\Config;

class Exp extends Carrier
{
    protected $client;
    protected $clientId;
    protected $accessKey;
    protected $mid;
    protected $osmdestination;
    public function __construct(ShippingOrderInterface $order, array $params = [])
    {
        parent::__construct($order, $params);

        $this->client = new Client([
            'base_uri' => 'https://OSMART.OSMWORLDWIDE.US/OSMApi/api/GetLabel'
        ]);

        $warehouseId = 1;
        if (isset($this->order->warehouse_id)) {
            $warehouseId = $this->order->warehouse_id;
        }

        $account = config('services.osm')[$warehouseId];
        $this->clientId = $account['clientId'];
        $this->accessKey = $account['accessKey'];
        $this->mid = $account['mid'];
        $this->osmdestination = $account['osmdestination'];
    }

    public function getLabel()
    {
        $response = $this->getLabelData();
        return $this->resolveResponse($response);
    }

    public function resolveResponse($response)
    {
        $base64PdfContent = $response['LabelBase64'];
        if (empty($base64PdfContent)) {
            throw new \Exception(__("exceptions.create-order-failed"));
        }
        $image = base64_decode($base64PdfContent);
        $im = new \Imagick();
        $im->setResolution(530, 532);
        $im->readimageblob($image);
        $im->setImageFormat('jpeg');
        $base64ImageContent = base64_encode($im->getImageBlob());

        $base64ImageUrl = $this->uploadBase64Image($base64ImageContent);

        return [
            'labelUrl' => $base64ImageUrl,
            'trackingNumber' => $response['TrackingNumber'],
            'totalCharge' => null,
        ];
    }

    public static function getHeader()
    {
        return [
            'Content-Type' => 'application/octet-stream',
        ];
    }


    protected function getLabelData()
    {
        $labelData = $this->sendGetLabelRequest();

        return [
            'LabelBase64' => isset($labelData['label']) ? $labelData['label'] : null,
            'TrackingNumber' => isset($labelData['tracking']) ? $labelData['tracking'] : null,
        ];
    }


    protected function sendGetLabelRequest()
    {
        $str = $this->getLabelRequest();
        $getLabelRequest = base64_encode($str);
        try {
            $res = Helper::curl('https://OSMART.OSMWORLDWIDE.US/OSMApi/api/GetLabel', $getLabelRequest, 1, 1);

            $xml_parser = xml_parser_create();
            if (!xml_parse($xml_parser, $res, true)) {
                Helper::WriteLog('zipto_sales', "[" . static::class . "] sendGetLabelRequest xml_parse error: " . json_encode([$res, $str]));
                throw new LogicException($res);
            }

            $xml = simplexml_load_string($res);

            $xmljson = json_encode($xml);
            $xml = json_decode($xmljson, true);
            return $xml;
        } catch (ClientException $exception) {
            $message = $exception->getMessage();
            if ($exception instanceof ClientException) {
                $requestBody = $exception->getRequest()->getBody();
                $responseBody = $exception->getResponse()->getBody();
                Helper::WriteLog('zipto_sales', "[" . static::class . "] Get Label error: {$message}, Request: {$requestBody}, Response: {$responseBody}");
            }
            throw new \Exception($message);
        }
    }

    protected function sendOrderStatusRequest()
    {
        $orderStatusUrl = str_replace('{packageId}', $this->order->orderId, static::ENDPOINTS['order_status']);

        try {
            $orderStatusResult = $this->client->request(
                'GET',
                $orderStatusUrl,
                [
                    'headers' => $this->getTokenHeader()
                ]
            );
        } catch (ClientException $exception) {
            $message = $exception->getMessage();
            $requestBody = $exception->getRequest()->getBody();
            $responseBody = $exception->getResponse()->getBody();
            Helper::WriteLog('zipto_sales', "[" . static::class . "] Get Order Status error: {$message}, Request: {$requestBody}, Response: {$responseBody}");
            return null;
        }

        Helper::WriteLog('zipto_sales', "[" . static::class . "] Get Label succeed: Request: {$this->order->orderId}, Response: code {$orderStatusResult->getStatusCode()}, {$orderStatusResult->getBody()}");
        return json_decode((string) $orderStatusResult->getBody(), true);
    }

    protected function getLabelRequest()
    {
        //        OSM service level,
        //        mail class,
        //        weight,
        //        name,
        //        company,
        //        address1,
        //        address2,
        //        city,
        //        state,
        //        zip code,
        //        OSM destination,
        //        mailer id,
        //        delivery confirmation,
        //        cost center,
        //        reference Id 1,
        //        reference id 2,
        //        reference id 3,
        //        reference id 4,
        //        label size,
        //        endorsement

        $mailclass = $this->order->shipping_channel_key == 'ZIPTO_PS' ? 1 : 2;
        $shipTo = $this->order->shipTo;
        $weight = 0.1;

        if ($this->order->order_type && $this->order->order_type == 'direct_order') {
            if ($mailclass == 2) {
                $weight = 0.1;
            } else {
                $weight = 1.1;
            }
        } else {
            if ($this->order->weightLBS()) {
                $weight = $this->order->weightLBS();
            }
        }

        return "<Context><ClientId>" . $this->clientId . "</ClientId><AccessKey>" . $this->accessKey . "</AccessKey>
<requestType>2</requestType>
<serviceLevel>1</serviceLevel>
<mailClass>" . $mailclass . "</mailClass>
<weight>" . $weight . "</weight>
<name>" . str_replace(',', '', $shipTo->contact_name) . "</name>
<company>" . str_replace(',', '', $shipTo->company_name) . "</company>
<address1>" . str_replace(',', '', $shipTo->street1) . "</address1>
<address2>" . str_replace(',', '', $shipTo->street2) . "</address2>
<city>" . $shipTo->city . "</city>
<state>" . $shipTo->state . "</state>
<zipCode>" . $shipTo->postal_code . "</zipCode>
<OSMDestination>" . $this->osmdestination . "</OSMDestination>
<MID>" . $this->mid . "</MID>
<delcon>Y</delcon>
<costCenter>1</costCenter>
<retCompany>ZIPTO</retCompany>
<retName>FULFILLMENT SERVICE</retName>
<retAddress1>4101 W 42nd Pl</retAddress1>
<retAddress2></retAddress2>
<retCity>Chicago</retCity>
<retState>IL</retState>
<retZip>60632</retZip>
<referenceId1>" . $this->order->remark . "</referenceId1>
<referenceId2>1</referenceId2>
<referenceId3>1</referenceId3>
<referenceId4>1</referenceId4>
<labelSize>4X6</labelSize>
<endorsement>0</endorsement>
</Context>";
    }

    protected function createOrderRequest()
    {
        $orderLength = $this->order->length;
        $orderWidth = $this->order->width;
        $orderHeight = $this->order->height;


        return [
            'Location' => 'ON',
            'Package' => [
                'PackageId' => $this->order->orderId,
                'ServiceCode' => $this->serviceCode(),
                'ShipToAddress' => $this->shipToAddress(),
                'Weight' => intval($this->order->weightG()),
                'Length' => (string) DimensionWithUnit::dimensionInUnit($orderLength, 'in'),
                'Width' => (string)  DimensionWithUnit::dimensionInUnit($orderWidth, 'in'),
                'Height' => (string)  DimensionWithUnit::dimensionInUnit($orderHeight, 'in'),
                'Skus' => $this->skus(),
                "Remark" => "remark",
                "SubmitLater" => false
            ]
        ];
    }

    protected function serviceCode()
    {
        return $this->params['Service']['Code'];
    }

    protected function skus()
    {
        return array_map(function ($item) {
            return [
                'Sku' => $item->commodity->SKU,
                'Quantity' => intval($item->count),
                'Weight' => ceil($item->commodity->weight),
                'DeclareValue' => floatval($item->commodity->declareValue),
                'DeclareNameEn' => substr($item->commodity->declareEnglishName, 0, 50),
                'DeclareNameCn' => $item->commodity->declareChineseName,
                'ProductName' => $item->commodity->declareChineseName
            ];
        }, $this->order->shipItems()->all());
    }

    protected function shipToAddress()
    {
        $address = $this->order->shipToAddress();
        $contact = $address->contact_name ?? $address->company_name;

        if (!$contact) {
            $contact = 'Amazon';
        }

        $shipToAddress = [
            'Country' => $address->country ?? 'US',
            'Province' => $address->state,
            'City' => $address->city,
            'Street1' => $address->street1,
            'Postcode' => substr($address->postal_code, 0, 5),
            'Contact' => $contact,
            'Name'   =>  $address->order->warehouse_code,
            'Phone' => $address->phone ?? '0000000000'
        ];

        if ($address->street2) {
            $shipToAddress['Street2'] = $address->street2;
        }

        if ($address->email) {
            $shipToAddress['Email'] = $address->email;
        }

        return $shipToAddress;
    }

    protected function customPrintOptions()
    {
        return [
            'Custom' // TODO
        ];
    }

    /**
     * 计算渠道额外的价格
     * @param bool $withOverResults
     * @return mixed
     * @throws LogicException
     */
    public function extraPrice($withOverResults=false)
    {
        $channel = $this->order->getShippingChannel();
        $volumeParam = $channel->getAttribute('vol_weight_parameter', 7000);

        $price = 0;
        $weight = (new WeightConverter($this->order->weight, 'g'))->getWeightInUnit('lb');

        $length =  DimensionWithUnit::dimensionInUnit($this->order->length, 'cm');
        $width =  DimensionWithUnit::dimensionInUnit($this->order->width, 'cm');
        $height =  DimensionWithUnit::dimensionInUnit($this->order->height, 'cm');

        $calcLength = $length + ($width + $height) * 2;

        $overlength = $calcLength > 330 && $calcLength <= 419;
        $overlengthWeight = $overlength ? 90 : 0;

        // 长*宽*高/体积重系数 单位为kg；乘以1000转化为g；再转化为磅
        $volumeWeight = round(($length * $width * $height / $volumeParam), 2) * 1000;
        $volumeWeight = (new WeightConverter($volumeWeight, 'g'))->getWeightInUnit('lb');

        $calcWeight = max($weight, $volumeWeight, $overlengthWeight);

        $lengthArr = [$length, $width, $height];
        rsort($lengthArr);

        if (
            $lengthArr[0] > 121 || // 最长边超过 121
            $lengthArr[1] > 76 || // 第二长边超过 76
            $calcWeight > 70 // 计费重量超过 70
        ) {
            $price += 6; // 运费加 6 USD
        }

        if ($overlength) {
            $price += 43.3; // 运费加 43.3 USD
        }

        if ($withOverResults) {
            return [
                "extra_price" => 0,
                "over_long_weight" => $overlengthWeight,
                "over_long" => false,
                "over_weight" => false,
            ];
        }

        return 0;
    }

    public function setBillThirdParty($key = null)
    {
    }

    public function getLabelAsync()
    {
    }

    public function getChargeAsync()
    {
    }

    public function voidShipping()
    {
        return false;
    }
}
