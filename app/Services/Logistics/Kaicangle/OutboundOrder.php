<?php

namespace App\Services\Logistics\Chukouyi;

use App\ShippingOrderInterface;
use App\DimensionWithUnit;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\ClientException;
use App\Services\Logistics\Carrier;

abstract class OutboundOrder extends Carrier
{
    protected static $accessTokenKey = null;
    protected static $refreshTokenKey = null;

    protected static $shippingChannelKey = null;
    protected static $shippingChannelName = null;

    protected $client;

    const USERNAME = '2441f44d6ed442ca8eb2791b64923f9c';
    const PASSWORD = 's6iI4rGr9lBnPK03MrIkjbpQvVlIJm1G';

    public function __construct(ShippingOrderInterface $order, array $params = [])
    {
        parent::__construct($order, $params);

        $this->client = new Client([
            'base_uri' => 'https://opene-dev.com',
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
        $labelResponse = $this->sendGetLabelRequest($response);

        return $labelResponse;
    }

    public function resolveResponse($response)
    {
        $base64PdfContent = $response['label_data'];
        if (empty($base64PdfContent)) {
            return null;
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
            'trackingNumber' => $response['tracking_code'],
            'totalCharge' => null,
        ];
    }

    protected function sendCreateOrderRequest()
    {
        $createOrderRequestJson = json_encode($this->createOrderRequest());
        \Log::info($createOrderRequestJson);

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
            \Log::info("Create order error: {$message}, Request: {$requestBody}, Response: {$responseBody}");
            return null;
        }
        \Log::info("Create order succeed: Request: {$createOrderRequestJson}, Response: code {$response->getStatusCode()}, {$response->getBody()}");
        return json_decode((string) $response->getBody(), true);
    }

    protected function sendGetLabelRequest($response)
    {
        $shipmentId = $response->oid;
        $getLabelRequestJson = json_encode($this->getLabelRequest());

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
            \Log::info("Get label error: {$message}, Request: {$requestBody}, Response: {$responseBody}");
            return null;
        }

        \Log::info("Get label succeed: Request: {$getLabelRequestJson}, Response: code {$getLabelResult->getStatusCode()}, {$getLabelResult->getBody()}");
        return json_decode((string) $getLabelResult->getBody(), true);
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
            'ref_id' => $this->order->orderId,
            'order_info' => [
                'vendor_scan' => true,
            ],
            'to_address' => $this->shipToAddress(),
            'parcel' => $this->parcel(),
            'items' => $this->items(),
            'services' => $this->serviceCode(),
        ];
    }

    protected function serviceCode()
    {
        return $this->params['Service']['Code'];
    }

    protected function parcel()
    {
        return [
            'data' => [
                "dimension" => [
                    "length" => (string) DimensionWithUnit::dimensionInUnit($this->order->length, 'in'),
                    "width" => (string) DimensionWithUnit::dimensionInUnit($this->order->width, 'in'),
                    "height" => (string) DimensionWithUnit::dimensionInUnit($this->order->height, 'in'),
                    "unit" => "in"
                ],
                "weight" => [
                    "value" => intval($this->order->weightG()),
                    "unit" => "g"
                ],
            ]
        ];
    }

    protected function items()
    {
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

        if ($address->email) {
            $shipToAddress['email'] = $address->email;
        }

        return [
            'data' => $shipToAddress
        ];
    }

    /**
     * 计算渠道额外的价格
     * @return int
     */
    public function extraPrice()
    {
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
