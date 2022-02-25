<?php

namespace App\Services\Logistics\Kaicangle;

use App\ShippingOrderInterface;
use App\DimensionWithUnit;
use Carbon\Carbon;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\ClientException;
use App\Services\Logistics\Carrier;
use App\Exceptions\LogicException;
use App\Helper;

abstract class DirectOrder extends Carrier
{
    protected $client;

    const USERNAME = 'ed8784d515384369acd1e210fa316c54';
    const PASSWORD = '1bcd104ac70411ea81ca6b3ea6278459';

    public function __construct(ShippingOrderInterface $order, array $params = [])
    {
        parent::__construct($order, $params);

        $this->client = new Client([
            'base_uri' => 'https://salezoom.cn',
            'auth' => [static::USERNAME, static::PASSWORD],
        ]);
    }

    const ENDPOINTS = [
        'create_order' => '/dbo/v1/shipment',
        'cancel_order' => '/dbo/v1/shipment/{shipmentId}/cancel',
        'get_label' =>    '/dbo/v1/shipment/{shipmentId}/label/b64',
    ];

    public function getLabel()
    {
        $response = $this->getLabelData();
        return $this->resolveResponse($response);
    }

    protected function getLabelData()
    {
        $response = $this->sendCreateOrderRequest();
        if (!$response) {
            throw new LogicException("Can't get oid from service.");
        }
        $labelResponse = $this->sendGetLabelRequest($response);

        return $labelResponse;
    }

    public function resolveResponse($response)
    {
        if (!isset($response->label_data)) {
            throw new LogicException("Can't get label from service.");
        }

        $base64PdfContent = $response->label_data;

        $image = base64_decode($base64PdfContent);
        $im = new \Imagick();
        $im->setResolution(530, 532);
        $im->readimageblob($image);
        $im->setImageFormat('jpeg');
        $base64ImageContent = base64_encode($im->getImageBlob());

        $base64ImageUrl = $this->uploadBase64Image($base64ImageContent);

        return [
            'labelUrl' => $base64ImageUrl,
            'trackingNumber' => $response->tracking_code,
            'totalCharge' => null,
        ];
    }

    protected function sendCreateOrderRequest()
    {
        $createOrderRequestJson = json_encode($this->createOrderRequest());
        Helper::WriteLog('zipto_sales', "[" . static::class . "] Create order Request: {$createOrderRequestJson}");

        try {
            $response = $this->client->request(
                'POST',
                static::ENDPOINTS['create_order'],
                [
                    'body' => $createOrderRequestJson,
                ]
            );
        } catch (ClientException $exception) {
            $message = $exception->getMessage();
            $requestBody = json_encode($exception->getRequest());
            $responseBody = $exception->getResponse()->getBody();

            $decode = json_decode($responseBody);
            if ($decode && isset($decode->error)) {
                throw new LogicException($decode->error);
            }

            Helper::WriteLog('zipto_sales', "[" . static::class . "] Create order error: {$message}, Request: {$requestBody}, Response: {$responseBody}");
            return null;
        }
        Helper::WriteLog('zipto_sales', "[" . static::class . "] Create order succeed: Request: {$createOrderRequestJson}, Response: code {$response->getStatusCode()}, {$response->getBody()}");
        return json_decode((string) $response->getBody());
    }

    protected function sendGetLabelRequest($response)
    {
        $shipmentId = $response->oid;
        $getLabelRequestJson = json_encode($this->getLabelRequest());
        Helper::WriteLog('zipto_sales', "[" . static::class . "] Get Label request: {$getLabelRequestJson}");

        try {
            $getLabelResult = $this->client->request(
                'POST',
                str_replace('{shipmentId}', $shipmentId, static::ENDPOINTS['get_label']),
                [
                    'body' => $getLabelRequestJson,
                ]
            );
        } catch (ClientException $exception) {
            $message = $exception->getMessage();
            $requestBody = json_encode($exception->getRequest());
            $responseBody = $exception->getResponse()->getBody();
            Helper::WriteLog('zipto_sales', "[" . static::class . "] Get Label error: {$message}, Request: {$requestBody}, Response: {$responseBody}");
            return null;
        }

        Helper::WriteLog('zipto_sales', "[" . static::class . "] Get Label successed: Request: {$getLabelRequestJson}, Response: code {$getLabelResult->getStatusCode()}, {$getLabelResult->getBody()}");
        return json_decode((string) $getLabelResult->getBody());
    }

    protected function getLabelRequest()
    {
        return [
            'label_format' => 'pdf',
        ];
    }

    protected function createOrderRequest()
    {
        return [
            'ref_id' => $this->order->orderId . "." . Carbon::now()->format('YmdHis.u'),
            'order_info' => [
                'vendor_scan' => true,
            ],
            'to_address' => $this->shipToAddress(),
            'from_address' => $this->shipFromAddress(),
            'parcel' => $this->parcel(),
            'items' => $this->items(),
            'services' => $this->serviceCode(),
        ];
    }

    protected function serviceCode()
    {
        $weight = intval($this->order->weightG());
        $pos = ($weight >= 455) ? 0 : 1;
        return $this->params['Service']['Code'][$pos];
    }

    protected function parcel()
    {
        $length = (string)DimensionWithUnit::dimensionInUnit($this->order->length, 'cm');
        $width = (string)DimensionWithUnit::dimensionInUnit($this->order->width, 'cm');
        $height = (string)DimensionWithUnit::dimensionInUnit($this->order->height, 'cm');
        $weight = intval($this->order->weightG());

        if (isset($this->order->order_type) && $this->order->order_type == 'direct_order') {
            $length = $length ?: 0.01;
            $width = $width ?: 0.01;
            $height = $height ?: 0.01;
            $weight = $weight ?: 0.01;
        }

        return [
            'data' => [
                "dimension" => [
                    "length" => $length,
                    "width" => $width,
                    "height" => $height,
                    "unit" => "cm"
                ],
                "weight" => [
                    "value" => $weight,
                    "unit" => "g"
                ],
            ]
        ];
    }

    protected function items()
    {
        if (isset($this->order->order_type) && $this->order->order_type == 'direct_order') {
            return [[
                'quantity' => 1,
                'product' => [
                    'data' => [
                        'description' => [
                            'content' => '遮阳伞'
                        ],
                        'value' => [
                            'amount' => 5,
                            'currency' => 'USD',
                        ],
                        'weight' => [
                            'value' => 500,
                            'unit' => 'g'
                        ],
                        'product_id' => '800000830'
                    ],
                ],
            ]];
        }

        return array_map(function ($item) {
            return [
                'quantity' => intval($item->count),
                'product' => [
                    'data' => [
                        'description' => [
                            'content' => $item->commodity->declareChineseName
                        ],
                        'value' => [
                            'amount' => floatval($item->commodity->declareValue),
                            'currency' => 'USD',
                        ],
                        'weight' => [
                            'value' => $item->commodity->weight,
                            'unit' => 'g'
                        ],
                        'product_id' => $item->commodity->SKU
                    ]
                ],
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
            'street1' => $address->street1,
            'city' => $address->city,
            'state' => $address->state,
            'postal_code' => substr($address->postal_code, 0, 5),
            'country' => $address->country ?? 'US',
            'name' => $contact,
            'phone' => $address->phone ?? '0000000000'
        ];

        if ($address->street2) {
            $shipToAddress['street2'] = $address->street2;
        }

        if (isset($address->email) && $address->email) {
            $shipToAddress['email'] = $address->email;
        }

        return [
            'data' => $shipToAddress
        ];
    }

    protected function shipFromAddress()
    {
        $address = $this->order->shipFromAddress();

        $shipFromAddress = [
            'street1' => $address->street1,
            'city' => $address->city,
            'name' => $address->contact_name,
            'postal_code' => $address->postal_code,
            'state' => $address->state,
            'country' => $address->country ?? 'US',
            'phone' => $address->phone ?? '0000000000'
        ];

        return [
            'data' => $shipFromAddress
        ];
    }

    /**
     * 计算渠道额外的价格
     * @param bool $withOverResults
     * @return mixed
     */
    public function extraPrice($params, $withOverResults = false)
    {
        if ($withOverResults) {
            return [
                "extra_price" => 0,
                "over_long_weight" => 0,
                "over_long" => false,
                "over_weight" => false,
            ];
        }

        return 0;
    }

    // TODO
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
