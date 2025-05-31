<?php

namespace App\Services\External\Sales;

use App\Exceptions\LogicException;
use App\Helper;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\ClientException;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Cache;

class WayfairService
{
    protected static $accessTokenKey = 'wayfair_access_token';

    public const AUTH_URL = 'https://sso.auth.wayfair.com/oauth/token';

    protected $client;
    protected $clientId;
    protected $clientSecret;

    protected $apiUrl = 'api.wayfair.com';
    protected $graphqlUrl = 'api.wayfair.com/v1/graphql';

    public function __construct($clientId, $clientSecret)
    {
        $this->client = new Client();

        $this->clientId = $clientId;
        $this->clientSecret = $clientSecret;

        $apiPrefix = App::environment('develop') ? 'https://sandbox.' : 'https://';
        $this->apiUrl = $apiPrefix . $this->apiUrl;
        $this->graphqlUrl = $apiPrefix . $this->graphqlUrl;
    }

    public function uploadBase64Image($b64Content, $poNumber)
    {
        $year = date('Y');
        $month = date('m');
        $key = "label-of-images/{$year}/{$month}/label-image-of-" . rand(1000, 9999) . '-Wayfair-' . $poNumber;

        return Helper::uploadBase64Image($b64Content, $key);
    }

    public function getKey()
    {
        return $this->clientId . '.' . static::$accessTokenKey;
    }

    public function getHeader($force = false)
    {
        $token = '';
        if (Cache::has($this->getKey()) && $force == false) {
            $token = Cache::get($this->getKey());
        } else {
            $token = $this->getToken();
        }

        return [
            'Content-Type' => 'application/json',
            'Cache-Control: no-cache',
            'Authorization' => "Bearer {$token}"
        ];
    }

    public function getToken()
    {
        try {
            $response = $this->client->post(
                static::AUTH_URL,
                [
                    'headers' => ['Content-Type' => 'application/json'],
                    'body' => json_encode([
                        'client_id' => $this->clientId,
                        'client_secret' => $this->clientSecret,
                        'audience' => $this->apiUrl,
                        'grant_type' => 'client_credentials'
                    ])
                ]
            );
        } catch (ClientException $exception) {
            $message = $exception->getMessage();
            $requestBody = $exception->getRequest()->getBody();
            $responseBody = $exception->getResponse()->getBody();
            Helper::WriteLog('zipto_sales', "[Wayfair] Get token error: {$message}, Request: {$requestBody}, Response: {$responseBody}");
            return null;
        }

        $json = json_decode((string) $response->getBody(), true);
        Cache::put($this->getKey(), $json['access_token'], $json['expires_in'] / 60);

        return $json['access_token'];
    }

    public function download(string $fileUrl)
    {
        Helper::WriteLog('zipto_sales', "[Wayfair] Download " . $fileUrl . " Start...");
        try {
            $response = $this->client->get($fileUrl, ['headers' => $this->getHeader()]);
        } catch (ClientException $exception) {
            $message = $exception->getMessage();
            $requestBody = $exception->getRequest()->getBody();
            $responseBody = $exception->getResponse()->getBody();
            Helper::WriteLog('zipto_sales', "[Wayfair] Download error: {$message}, Request: {$requestBody}, Response: {$responseBody}");
            return null;
        }
        Helper::WriteLog('zipto_sales', "[Wayfair] Download " . $fileUrl . " End...");

        return $response->getBody()->getContents();
    }

    public function sendRequest(string $query, $variables = [], $json = false)
    {
        try {
            $requestJSON = ['query' => $query, 'variables' => $variables];
            Helper::WriteLog('zipto_sales', "[Wayfair] Request: " . json_encode($requestJSON));
            $response = $this->client->post(
                $this->graphqlUrl,
                [
                    'headers' => $this->getHeader(),
                    'json' => $requestJSON,
                ]
            );
        } catch (ClientException $exception) {
            $message = $exception->getMessage();
            $requestBody = $exception->getRequest()->getBody();
            $responseBody = $exception->getResponse()->getBody();
            Helper::WriteLog('zipto_sales', "[Wayfair] Request error: {$message}, Request: {$requestBody}, Response: {$responseBody}");
            return null;
        }

        $body = (string) $response->getBody();
        Helper::WriteLog('zipto_sales', "[Wayfair] Response: " . $body);

        return $json ? json_decode($body, true) : $body;
    }

    public function getOrders($limit = 100)
    {
        $query = 'query getDropshipPurchaseOrders {getDropshipPurchaseOrders(limit: ' . $limit . ',hasResponse: false,sortOrder: DESC) {poNumber,poDate,estimatedShipDate,customerName,customerAddress1,customerAddress2,customerCity,customerState,customerPostalCode,orderType,shippingInfo {shipSpeed,carrierCode},packingSlipUrl,warehouse {id,name,address {name,address1,address2,address3,city,state,country,postalCode}},products {partNumber,quantity,price,event {id,type,name,startDate,endDate}},shipTo {name,address1,address2,address3,city,state,country,postalCode,phoneNumber}}}';
        $variables = null;

        return $this->sendRequest($query, $variables, true);
    }

    public function acceptOrder(string $poNumber, string $shipSpeed, array $items)
    {
        $query = 'mutation acceptOrder($poNumber: String!, $shipSpeed: ShipSpeed!, $lineItems: [AcceptedLineItemInput!]!) {'
            . '    purchaseOrders {'
            . '        accept('
            . '          poNumber: $poNumber,'
            . '          shipSpeed: $shipSpeed,'
            . '          lineItems: $lineItems'
            . '        ) {'
            . '        id,'
            . '        handle,'
            . '        status,'
            . '        submittedAt,'
            . '        completedAt'
            . '        }'
            . '    }'
            . '}';
        $variables = [
            'poNumber' => $poNumber,
            'shipSpeed' => $shipSpeed,
            'lineItems' => $items,
        ];

        return $this->sendRequest($query, $variables, true);
    }

    public function registerOrders(string $poNumber, int $warehouseId = null, string $requestForPickupDate = null)
    {
        $query = 'mutation register ($params: RegistrationInput!) { '
            . '  purchaseOrders { '
            . '    register(registrationInput: $params) { '
            . '      id '
            . '      eventDate '
            . '      poNumber'
            . '      consolidatedShippingLabel { '
            . '        url '
            . '      } '
            . '      billOfLading { '
            . '        url '
            . '      } '
            . '    } '
            . '  } '
            . '} ';

        $params = ['poNumber' => $poNumber];
        if (!empty($warehouseId)) {
            $params['warehouseId'] = $warehouseId;
        }
        if (!empty($requestForPickupDate)) {
            $params['requestForPickupDate'] = $requestForPickupDate;
        }

        return $this->sendRequest($query, ['params' => $params], true);
    }

    public function getShippingInfo(string $poNumber)
    {
        $query = 'query labelGenerationEvents($params: [LabelGenerationEventFilterInput!]) { '
            . '  labelGenerationEvents(filters: $params) { '
            . '    generatedShippingLabels { '
            . '      numberOfLabels '
            . '      trackingNumber '
            . '      carrierCode '
            . '      carrier '
            . '    } '
            . '  } '
            . '} ';
        $params = [['field' => 'poNumber', 'equals' => $poNumber]];

        return $this->sendRequest($query, ['params' => $params], true);
    }

    public function getLabel(string $poNumber, int $warehouseId = null, string $requestForPickupDate = null, bool $billOfLanding = false)
    {
        $response = $this->registerOrders($poNumber, $warehouseId, $requestForPickupDate);

        if ($billOfLanding) {
            if (!isset($response['data']['purchaseOrders']['register']['billOfLading']['url'])) {
                throw new LogicException(Helper::trans('wayfair-service.get-label.bill-of-landing-not-found'));
            }

            $labelUrl = $response['data']['purchaseOrders']['register']['consolidatedShippingLabel']['url'];
        } else {
            if (!isset($response['data']['purchaseOrders']['register']['consolidatedShippingLabel']['url'])) {
                throw new LogicException(Helper::trans('wayfair-service.get-label.shipping-label-not-found'));
            }

            $labelUrl = $response['data']['purchaseOrders']['register']['consolidatedShippingLabel']['url'];
        }

        $packingSlipUrl = $this->apiUrl . "/v1/packing_slip/" . $poNumber;
        Helper::WriteLog('zipto_sales', "[Wayfair] PackingSlip Url: " . $packingSlipUrl);
        $packingSlipContent = $this->download($packingSlipUrl);
        $packingSlipImageContent = base64_encode($packingSlipContent);
        $packingSlipImageUrl = $this->uploadBase64Image($packingSlipImageContent, $poNumber);

        Helper::WriteLog('zipto_sales', "[Wayfair] Label Url: " . $labelUrl);
        $labelContent = $this->download($labelUrl);
        $labelImageContent = base64_encode($labelContent);
        $labelImageUrl = $this->uploadBase64Image($labelImageContent, $poNumber);

        if (!preg_match("/(\d+)/", $poNumber, $matches)) {
            throw new LogicException(Helper::trans('wayfair-service.get-label.invalid-po-number', ['poNumber' => $poNumber]));
        }

        $shippingInfo = $this->getShippingInfo($matches[1]);

        return array_merge([
            'labelUrl' => $labelImageUrl,
            'packingSlipUrl' => $packingSlipImageUrl
        ], $shippingInfo);
    }

    public function sendShipNotification($orderMeta)
    {
        $query = 'mutation shipment($notice: ShipNoticeInput!) { '
            . '  purchaseOrders {'
            . '    shipment(notice: $notice) { '
            . '      id,'
            . '      handle,'
            . '      status,'
            . '      submittedAt,'
            . '      completedAt'
            . '  }'
            . '}';
        $params = [
            'poNumber' => $orderMeta['poNumber'],
            "supplierId" => $orderMeta['supplierId'],
            "packageCount" => $orderMeta['packageCount'],
            "weight" => $orderMeta['weight'],
            "volume" => $orderMeta['volume'],
            "carrierCode" => $orderMeta['carrierCode'],
            "shipSpeed" => $orderMeta['shipSpeed'],
            "trackingNumber" => $orderMeta['trackingNumber'],
            "shipDate" => $orderMeta['shipDate'],
            "sourceAddress" => [
                "name" => $orderMeta['sourceAddress']['name'],
                "streetAddress1" => $orderMeta['sourceAddress']['address']['address1'],
                "city" => $orderMeta['sourceAddress']['address']['city'],
                "state" => $orderMeta['sourceAddress']['address']['state'],
                "postalCode" => $orderMeta['sourceAddress']['address']['postalCode'],
                "country" => $orderMeta['sourceAddress']['address']['country']
            ],
            "destinationAddress" => [
                "name" => $orderMeta['destinationAddress']['name'],
                "streetAddress1" => $orderMeta['destinationAddress']['address1'],
                "city" => $orderMeta['destinationAddress']['city'],
                "state" => $orderMeta['destinationAddress']['state'],
                "postalCode" => $orderMeta['destinationAddress']['postalCode'],
                "country" => $orderMeta['destinationAddress']['country']
            ],
        ];

        return $this->sendRequest($query, ['notice' => $params], true);
    }
}
