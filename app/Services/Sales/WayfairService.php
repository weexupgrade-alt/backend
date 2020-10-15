<?php

namespace App\Services\Sales;

use App\Helper;
use zgldh\QiniuStorage\QiniuStorage;
use Qiniu\Storage\UploadManager;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\ClientException;
use Illuminate\Support\Facades\Cache;
use LogicException;

class WayfairService
{
    protected static $accessTokenKey = 'wayfair_access_token';

    // const CLIENT_ID = 'MH1hqnFPpDz12lxub91-_Q';
    // const CLIENT_SECRET = 'l8nHMwt9Hwy3yNGKn_JoKN7xoY80-piXHd1XCJeCj_fYQg7Sx-2c-SehvSfIC571DXPO8-BG1QzGXnxqncXVpA';

    // const API_URL = 'https://sandbox.api.wayfair.com/v1/graphql';
    // const AUTH_URL = 'https://sso.auth.wayfair.com/oauth/token';

    // const CLIENT_ID = 't4exJvVaWCss1lJyRQF-vQ';
    // const CLIENT_SECRET = 'EHFrCiuIWR4pVk7OQusrVZwfBClCHC2xjtgj343Dr5PFtdttVNr8gZcDPFes8G9Ai8v3OoF2LnBRjxeXz4yQoA';

    const API_URL = 'https://api.wayfair.com/v1/graphql';
    const AUTH_URL = 'https://sso.auth.wayfair.com/oauth/token';

    protected $client;
    protected $clientId;
    protected $clientSecret;

    public function __construct($clientId, $clientSecret)
    {
        $this->client = new Client();

        $this->clientId = $clientId;
        $this->clientSecret = $clientSecret;
    }

    public function uploadBase64Image($b64Content, $poNumber)
    {
        $disk = QiniuStorage::disk('qiniu');
        $token = $disk->uploadToken();
        $uploadMgr = new UploadManager();
        $key = 'label-image-of-' . rand(1000, 9999) . '-Wayfair-' . $poNumber;
        $fileContent = "data:image/jpeg;base64,{$b64Content}";

        list($ret, $err) = $uploadMgr->putFile($token, $key, $fileContent);

        if ($err !== null) {
            throw new LogicException('Label上传失败');
        } else {
            return $ret['key'];
        }
    }

    public function getHeader($force = false)
    {
        $token = '';
        if (Cache::has(static::$accessTokenKey) && $force == false) {
            $token = Cache::get(static::$accessTokenKey);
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
                        'audience' => 'https://api.wayfair.com/',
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
        Cache::put(static::$accessTokenKey, $json['access_token'], $json['expires_in'] / 60);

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
                static::API_URL,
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
                throw new LogicException("Register orders failed...BillOfLanding not found...");
            }

            $labelUrl = $response['data']['purchaseOrders']['register']['consolidatedShippingLabel']['url'];
        } else {
            if (!isset($response['data']['purchaseOrders']['register']['consolidatedShippingLabel']['url'])) {
                throw new LogicException("Register orders failed...ShippingLabel not found...");
            }

            $labelUrl = $response['data']['purchaseOrders']['register']['consolidatedShippingLabel']['url'];
        }

        $packingSlipUrl = "https://api.wayfair.com/v1/packing_slip/" . $poNumber;
        Helper::WriteLog('zipto_sales', "[Wayfair] PackingSlip Url: " . $packingSlipUrl);
        $packingSlipContent = $this->download($packingSlipUrl);
        $packingSlipImageContent = base64_encode($packingSlipContent);
        $packingSlipImageUrl = $this->uploadBase64Image($packingSlipImageContent, $poNumber);

        Helper::WriteLog('zipto_sales', "[Wayfair] Label Url: " . $labelUrl);
        $labelContent = $this->download($labelUrl);
        $labelImageContent = base64_encode($labelContent);
        $labelImageUrl = $this->uploadBase64Image($labelImageContent, $poNumber);

        if (!preg_match("/(\d+)/", $poNumber, $matches)) {
            throw new LogicException("Invalid poNumber {$poNumber}");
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
