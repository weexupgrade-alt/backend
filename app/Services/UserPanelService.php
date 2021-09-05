<?php

namespace App\Services;

use Exception;
use Helper;
use Carbon\Carbon;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\ClientException;

class UserPanelService
{
    protected $client;

    public function __construct()
    {
        $this->client = new Client([
            'base_uri' => config('services.userpanel.server_uri')
        ]);
    }

    public function createUser($user)
    {
        try {
            Helper::WriteLog('user-service-api', "Request User: " . json_encode($user));

            $response = $this->client->request('POST', '/users', [
                'json' => [
                    'id' => $user->id,
                    'username' => $user->username,
                    'email' => $user->email,
                    'latest_billed_at' => Carbon::now()->setTimezone('UTC')->startOfDay(),
                    'bill_term' => 1,
                    'bill_term_type' => 'monthly',
                    'status' => $user->state == 'disabled' ? $user->state : 'active',
                ],
            ]);
            $body = (string) $response->getBody();

            Helper::WriteLog('user-service-api', "Response User: " . $body);
            return $body;
        } catch (ClientException $exception) {
            $message = $exception->getMessage();
            $requestBody = json_encode($exception->getRequest());
            $responseBody = $exception->getResponse()->getBody();
            Helper::WriteLog('user-service-api', "Error: {$message}, Request: {$requestBody}, Response: {$responseBody}");
            return null;
        }
    }

    public function createChargeDetail($detail)
    {
        try {
            Helper::WriteLog('user-service-api', "Request ChargeDetail: " . json_encode($detail));

            $name = $this->toName($detail->name);

            $response = $this->client->request('POST', '/invoices', [
                'json' => [
                    'name' => $name,
                    'mode' => 'once',
                    'warehouse_id' => $detail->warehouse_id,
                    'identifier' => $detail->chargeable_id,
                    'identifier_type' => $detail->chargeable_type,
                    'charged_at' => $detail->plan_paid_at,
                    'plan_amount' => $detail->plan_amount,
                ],
            ]);
            $body = (string) $response->getBody();

            Helper::WriteLog('user-service-api', "Response ChargeDetail: " . $body);
            return $body;
        } catch (ClientException $exception) {
            $message = $exception->getMessage();
            $requestBody = json_encode($exception->getRequest());
            $responseBody = $exception->getResponse()->getBody();
            Helper::WriteLog('user-service-api', "Error: {$message}, Request: {$requestBody}, Response: {$responseBody}");
            return null;
        }
    }

    private function toName($name)
    {
        switch ($name) {
            case '运费':
                return 'SHIPPING';
            case '运费附加费':
                return 'SHIPPING_ADDITIONAL';
            case '签收费':
                return 'SIGCON';
            case '处理费':
                return 'HANDLE';
            case '包材费':
                return 'PACKING';
            case '服务费':
                return 'SERVICE';
            case '燃油费':
                return 'FUEL';
            case '换标费':
                return 'CHANGE_BARCODE';
            case '滞纳金':
                return 'LATE_PAYMENT';
            case '品类费':
                return 'CATEGORY';
            case '仓储费':
                return 'STORAGE';
            case '弃置费':
                return 'DISCARD';
            case '拍照费':
                return 'TAKE_PHOTO';
            case '自提费':
                return 'PICKUP_SELF';
            case '清点费':
                return 'CHECK';
            case '优先入库费':
                return 'INBOUND_FIRST';
            case '优先出库费':
                return 'OUTBOUND_FIRST';
            case '延迟处理费':
                return 'HANDLE_TIMEOUT';
            case '卸柜费':
                return 'UNLOADING';
            case '当场卸柜费':
                return 'LIVE_UNLOADING';
            case '卸柜箱数附加费':
                return 'UNLOADING_BOXES';
            case '卸柜SKU附加费':
                return 'UNLOADING_SKUS';
            default:
                return null;
        }
    }
}
