<?php

namespace App\Services\Logistics;

use App\DimensionConverter;
use App\Exceptions\LogicException;
use App\Incrementer;
use App\WeightConverter;
use App\Helper;
use Cache;

class Dhl extends Carrier
{
    const USERNAME = 'pacificasiana.track';
    const PASSWORD = 'tbbaewpm';
    const CLIENT_ID = '35515';
    const PICKUP_ACCOUNT = '5329356';
    const DISTRIBUTION_CENTER = 'USORD1';

    const TOKEN_CACHE_KEY = 'dhl_access_token';

    const ENDPOINTS = [
        'get_token' => 'https://api.dhlglobalmail.com/v2/auth/access_token',
        'get_label' => 'https://api.dhlglobalmail.com/v2/label/multi/image.json'
    ];

    /**
     * get shipping label from api server
     * @return array label image url and tracking number
     * @throws LogicException
     */
    public function getLabel()
    {
        $response = $this->sendGetLabelRequest();
        return $this->resolveResponse($response);
    }

    public function resolveResponse($response)
    {
        $responseArray = json_decode($response, true);

        if (empty($responseArray)) {
            throw new LogicException("服务不可用，请联系物流渠道");
        }

        if (isset($responseArray['meta']['error'])) {
            if ($responseArray['meta']['error'][0]['error_type'] == 'INVALID_TOKEN') {
                Cache::forget(static::TOKEN_CACHE_KEY);
                return $this->getLabel();
            }

            $errorMessage = $responseArray['meta']['error'][0]['error_message'];
            throw new LogicException($errorMessage);
        }

        if ($responseArray['data']['shipments'][0]['status']['code'] == 'ERROR') {
            $errors = $responseArray['data']['shipments'][0]['packages'][0]['errors'];
            $errorsString = $this->errorsToString($errors);

            throw new LogicException($errorsString);
        }

        if ($this->isInternationalShipping()) {
            $trackingNumber = $this->order->dhl_packing_id . $this->order->dhl_packing_request_id;
        } else {
            $trackingNumber = $this->grabTrackingNumberFromResponse($response);
        }

        $base64ImageContent = $responseArray['data']['shipments'][0]['packages'][0]['responseDetails']['labelDetails'][0]['labelData'];
        $base64ImageUrl = $this->uploadBase64Image($base64ImageContent);

        return [
            'labelUrl' => $base64ImageUrl,
            'trackingNumber' => $trackingNumber,
            'totalCharge' => null,
        ];
    }

    public function errorsToString($errors)
    {
        $res = '';
        foreach ($errors as $error) {
            $res .= "{$error['errorMessage']}.";
        }
        return $res;
    }

    public function getLabelAsync()
    {
        return $this->sendGetLabelRequestAsync()->then(function ($content) {
            return $this->resolveResponse($content);
        });
    }

    public function getChargeAsync()
    {
    }

    protected function grabTrackingNumberFromResponse($response)
    {
        preg_match('/\d{30}/', $response, $match);
        return substr($match[0], 8);
    }

    protected function sendGetLabelRequestAsync()
    {
        $request = $this->getLabelRequest();
        $requestJson = json_encode($request);

        $params = [
            'access_token' => static::getAccessToken(),
            'client_id' => static::CLIENT_ID
        ];

        $labelRequestUrl = static::ENDPOINTS['get_label'] . '?' . http_build_query($params);

        return $this->sendPostRequestAsync(
            $labelRequestUrl,
            ['Content-Type' =>  'application/json'],
            $requestJson
        );
    }

    protected function sendGetLabelRequest()
    {
        $request = $this->getLabelRequest();
        $requestJson = json_encode($request);

        $params = [
            'access_token' => static::getAccessToken(),
            'client_id' => static::CLIENT_ID
        ];

        $labelRequestUrl = static::ENDPOINTS['get_label'] . '?' . http_build_query($params);

        $result = $this->sendPostRequest(
            $labelRequestUrl,
            ['Content-Type: application/json'],
            $requestJson
        );

        return $result;
    }

    protected function getLabelRequest()
    {
        return [
            'shipments' => [
                $this->getShipmentRequest()
            ]
        ];
    }

    protected function getShipmentRequest()
    {
        return [
            'pickup' => static::PICKUP_ACCOUNT,
            'distributionCenter' => static::DISTRIBUTION_CENTER,
            'packages' => [
                $this->getPackageRequest()
            ]
        ];
    }

    protected function getPackageRequest()
    {
        $packageRequestArray = [
            'consigneeAddress' => $this->getConsigneeAddress(),
            'returnAddress' => $this->getReturnAddress(),
            'packageDetails' => $this->getPackageDetails()
        ];

        if ($this->isInternationalShipping()) {
            $packageRequestArray['customsDetails'] = $this->getCustomsDetails();
        }

        return $packageRequestArray;
    }

    protected function getCustomsDetails()
    {
        return [
            [
                'itemDescription' => $this->getPackageDescription(),
                'countryOfOrigin' => 'US',
                'packagedQuantity' => $this->order->totalCommoditiesCount(),
                'itemValue' => $this->order->itemsValue(),
                'skuNumber' => mb_substr($this->getPackageDescription(), 0, 20)
            ]
        ];
    }

    protected function getPackageDetails()
    {
        $orderWeight = $this->order->weight;
        $weightOz = (new WeightConverter($orderWeight, 'g'))->getWeightInUnit('oz');
        if ($weightOz < 1) {
            $weightOz = 1;
        }

        return [
            'currency' => 'USD',
            'height' => (new DimensionConverter($this->order->height, 'cm'))->getDimensionInUnit('in'),
            'length' => (new DimensionConverter($this->order->length, 'cm'))->getDimensionInUnit('in'),
            'width' => (new DimensionConverter($this->order->width, 'cm'))->getDimensionInUnit('in'),
            'orderedProduct' => $this->params['orderedProduct'],
            'packageId' => $this->getOrderDHLPackingId($this->order),
            'serviceEndorsement' => 1,
            'weight' => $weightOz,
            'weightUom' => 'OZ',
            'mailType' => 2,
            'dimensionUom' => 'IN',
            'packageDesc' => mb_substr($this->getPackageDescription(), 0, 50),
            'dutiesPaid' => 'N'
        ];
    }

    protected function getOrderDHLPackingId($order)
    {
        $packingId = $order->dhl_packing_id;
        $requestId = 'R' . rand(100, 999);
        if (is_null($packingId)) {
            $today = date('Ymd');
            $orderedProduct = $this->params['orderedProduct'];
            $namespace = 'DHL_PACKING' . $today;
            $id = str_pad(Incrementer::nextVal($namespace), 4, '0', STR_PAD_LEFT);
            $packingId = 'PAGM' . $orderedProduct . $today . $id;
            $order->dhl_packing_id = $packingId;
        }

        $order->dhl_packing_request_id = $requestId;
        $order->dhl_packing_is_closeout = false;
        $order->save();

        return $packingId . $requestId;
    }

    protected function getConsigneeAddress()
    {
        $shipTo = $this->order->shipToAddress();

        $consigneeAddress = [
            'address1' => $shipTo->street1,
            'address2' => $shipTo->street2,
            'city' => $shipTo->city,
            'name' => $shipTo->contact_name,
            'postalCode' => $shipTo->postal_code,
            'state' => $shipTo->state
        ];

        if ($this->isInternationalShipping()) {
            $consigneeAddress['country'] = $shipTo->country ?? 'US';
            $consigneeAddress['address3'] = $shipTo->street3;
        }

        return $consigneeAddress;
    }

    protected function getReturnAddress()
    {
        $fromAddress = $this->order->shipFromAddress();

        $returnAddressArray = [
            'address1' => $fromAddress->street1,
            'city' => $fromAddress->city,
            'name' => $fromAddress->contact_name,
            'postalCode' => $fromAddress->postal_code,
            'state' => $fromAddress->state,
            'country' => $fromAddress->country ?? 'US'
        ];

        return $returnAddressArray;
    }

    public static function getAccessToken()
    {
        if (Cache::has(static::TOKEN_CACHE_KEY)) {
            return Cache::get(static::TOKEN_CACHE_KEY);
        }

        $tokenResponse = static::getAccessTokenFromApiServer();

        $token = $tokenResponse['data']['access_token'];
        $expiresIn = $tokenResponse['data']['expires_in'];

        Cache::put(static::TOKEN_CACHE_KEY, $token, $expiresIn / 60);
        Helper::WriteLog('zipto_api', "[DHL Token]" . $token . ", " . $expiresIn);

        return $token;
    }

    public static function getAccessTokenFromApiServer()
    {
        $params = [
            'username' => static::USERNAME,
            'password' => static::PASSWORD
        ];

        $url = static::ENDPOINTS['get_token'] . '?' . http_build_query($params);

        return json_decode(file_get_contents($url), true);
    }

    /**
     * http://api.dhlglobalmail.com/docs/v2/closeout.html
     * @param $orderIds
     * @return string
     */
    public static function getManifests($orderIds, $json = false)
    {
        $url = 'https://api.dhlglobalmail.com/v2/locations/' . static::PICKUP_ACCOUNT . '/closeout/multi';

        $params = [
            'access_token' => static::getAccessToken(),
            'client_id' => static::CLIENT_ID
        ];

        $requestUrl = $url . '?' . http_build_query($params);

        $postData = [
            'closeoutRequests' => [
                [
                    'packages' => array_values($orderIds->map(function ($orderId) {
                        return [
                            'packageId' => $orderId
                        ];
                    })->all())
                ]
            ]
        ];

        Helper::WriteLog('zipto_sales', "[DHL] Request URL: " . $requestUrl . ", PostData: " . json_encode($postData));
        $response = static::postRequest(
            $requestUrl,
            ['Content-Type: application/json'],
            json_encode($postData)
        );
        Helper::WriteLog('zipto_sales', "[DHL] Response: " . $response);

        if ($json) {
            return $response;
        }

        $responseJson = json_decode($response, true);

        if (isset($responseJson['meta']['error'])) {
            if ($responseJson['meta']['error'][0]['error_type'] == 'INVALID_TOKEN') {
                Cache::forget(static::TOKEN_CACHE_KEY);
                return static::getManifests($orderIds);
            }

            $errorMessage = $responseJson['meta']['error'][0]['error_message'];
            throw new LogicException($errorMessage);
        }

        if (isset($responseJson['data']['closeouts']['errors'][0]['errorMessage'])) {
            throw new LogicException($responseJson['data']['closeouts']['errors'][0]['errorMessage']);
        }

        return $responseJson['data']['closeouts'][0]['manifests'][0]['url'];
    }

    public function setBillThirdParty($key = null)
    {
    }

    public function voidShipping()
    {
        return false;
    }
}
