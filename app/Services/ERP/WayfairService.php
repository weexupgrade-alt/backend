<?php

namespace App\Services\ERP;

use App\Helper;
use Hashids\Hashids;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\ClientException;
use Illuminate\Support\Facades\Cache;
use LogicException;

class WayfairService
{
    protected static $accessTokenKey = 'wayfair_access_token';

    const CLIENT_ID = 'MH1hqnFPpDz12lxub91-_Q';
    const CLIENT_SECRET = 'l8nHMwt9Hwy3yNGKn_JoKN7xoY80-piXHd1XCJeCj_fYQg7Sx-2c-SehvSfIC571DXPO8-BG1QzGXnxqncXVpA';

    const API_URL = 'https://sandbox.api.wayfair.com/v1/graphql';
    const AUTH_URL = 'https://sso.auth.wayfair.com/oauth/token';

    protected $client;

    public function __construct()
    {
        $this->client = new Client();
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
                        'client_id' => static::CLIENT_ID,
                        'client_secret' => static::CLIENT_SECRET,
                        'audience' => 'https://sandbox.api.wayfair.com/',
                        'grant_type' => 'client_credentials'
                    ])
                ]
            );
        } catch (ClientException $exception) {
            $message = $exception->getMessage();
            $requestBody = $exception->getRequest()->getBody();
            $responseBody = $exception->getResponse()->getBody();
            \Log::error("[Wayfair] Get token error: {$message}, Request: {$requestBody}, Response: {$responseBody}");
            return null;
        }

        $json = json_decode((string) $response->getBody(), true);
        Cache::put(static::$accessTokenKey, $json['access_token'], $json['expires_in'] / 60);

        return $json['access_token'];
    }

    public function download(string $fileUrl): array
    {
        try {
            $response = $this->client->get($fileUrl, ['headers' => $this->getHeader()]);
        } catch (ClientException $exception) {
            $message = $exception->getMessage();
            $requestBody = $exception->getRequest()->getBody();
            $responseBody = $exception->getResponse()->getBody();
            \Log::error("[Wayfair] Download error: {$message}, Request: {$requestBody}, Response: {$responseBody}");
            return null;
        }
        //WF API returns this header in this format: attachment; filename="DE123456789.pdf"
        preg_match_all("/\w+\.\w+/", $response->getHeader('Content-Disposition')[0], $output);
        $fileName = $output[0][0];

        return [
            'fileName'    => $fileName,
            'fileContent' => $response->getBody()->getContents()
        ];
    }

    public function sendRequest(string $query, $variables = [], $json = false)
    {
        try {
            $requestJSON = ['query' => $query, 'variables' => $variables];
            \Log::info("[Wayfair] Request: " . json_encode($requestJSON));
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
            \Log::error("[Wayfair] Request error: {$message}, Request: {$requestBody}, Response: {$responseBody}");
            return null;
        }

        $body = (string) $response->getBody();
        \Log::info("[Wayfair] Response: " . $body);

        return $json ? json_decode($body, true) : $body;
    }

    public function getOrders()
    {
        $query = 'query getDropshipPurchaseOrders {'
            . '	getDropshipPurchaseOrders('
            . '		limit: 10,'
            . '		hasResponse: false'
            . '	) {'
            . '		poNumber,'
            . '		poDate,'
            . '		estimatedShipDate,'
            . '		customerName,'
            . '		customerAddress1,'
            . '		customerAddress2,'
            . '		customerCity,'
            . '		customerState,'
            . '		customerPostalCode,'
            . '		orderType,'
            . '		shippingInfo {'
            . '			shipSpeed,'
            . '			carrierCode'
            . '		},'
            . '		packingSlipUrl,'
            . '		warehouse {'
            . '			id,'
            . '			name,'
            . '			address {'
            . '				name,'
            . '				address1,'
            . '				address2,'
            . '				address3,'
            . '				city,'
            . '				state,'
            . '				country,'
            . '				postalCode'
            . '			}'
            . '		},'
            . '		products {'
            . '			partNumber,'
            . '			quantity,'
            . '			price,'
            . '			event {'
            . '				id,'
            . '				type,'
            . '				name,'
            . '				startDate,'
            . '				endDate'
            . '			}'
            . '		},'
            . '		shipTo {'
            . '			name,'
            . '			address1,'
            . '			address2,'
            . '			address3,'
            . '			city,'
            . '			state,'
            . '			country,'
            . '			postalCode,'
            . '			phoneNumber'
            . '		}'
            . '	}';
        $variables = null;

        return $this->sendRequest($query, $variables, true);
    }

    public function acceptOrder(string $poNumber, string $shipSpeed)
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
            'lineItems' => [
                [
                    'partNumber' => 'EISWAU1003AA2',
                    'quantity' => '1',
                    'unitPrice' => '27',
                    'estimatedShipDate' => '2020-08-08 10:16:44.000000 -04:00',
                ]
            ]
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

        return $this->sendRequest($query, ['params' => $params]);
    }

    public function getLabel(string $poNumber, int $warehouseId = null, string $requestForPickupDate = null)
    {
        $response = $this->registerOrders($poNumber, $warehouseId, $requestForPickupDate);
        $labelUrl = $response['data']['purchaseOrders']['register']['consolidatedShippingLabel']['url'];
        $fileResponse = $this->download($labelUrl);

        if (!preg_match("/(\d+)/", $poNumber, $matches)) {
            throw new LogicException("Invalid poNumber {$poNumber}");
        }

        $shippingInfo = $this->getShippingInfo($matches[1]);

        return array_merge($fileResponse, $shippingInfo);
    }
}
