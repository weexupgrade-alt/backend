<?php

namespace App\Services;

use DB;
use Helper;
use Carbon\Carbon;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\ClientException;
use LogicException;

class UserPanelService
{
    protected $client;

    const NAME_SHIPPING = 'shipping';
    const NAME_HANDLE = 'handle';
    const NAME_PACKING = 'packing';
    const NAME_STORAGE = 'storage';
    const NAME_CHANGE_BARCODE = 'change_barcode';
    const NAME_PICKUP_SELF = 'pickup_self';

    const MODE_DEFAULT = 'default';
    const MODE_BY_MONTH = 'by_month';
    const MODE_BY_VENDOR = 'by_vendor';

    const TYPE_COMMODITY = 'commodity';
    const TYPE_VIRTUAL_COMMODITY = 'virtual_commodity';
    const TYPE_BULK_COMMODITY = 'bulk_commodity';

    public function __construct()
    {
        $this->client = new Client([
            'base_uri' => config('services.userpanel.server_uri')
        ]);
    }

    public function getUserCreditLeft($userId)
    {
        try {
            Helper::WriteLog('user-service-api', "Request User Credit: " . json_encode([$userId]));

            $response = $this->client->request('GET', "/users/{$userId}/credit");
            $body = (string) $response->getBody();

            Helper::WriteLog('user-service-api', "Response User Credit: " . $body);

            $res = json_decode($body, true);

            if (empty($res) || !isset($res['data'])) {
                return null;
            }

            return $res['data'];
        } catch (ClientException $exception) {
            $message = $exception->getMessage();
            $requestBody = json_encode($exception->getRequest());
            $responseBody = $exception->getResponse()->getBody();
            Helper::WriteLog('user-service-api', "Error: {$message}, Request: {$requestBody}, Response: {$responseBody}");
            return null;
        }
    }

    public function getSpecificVendorConfig($userId, $warehouseId, $shippingChannelKey, $mode = 'shipping')
    {
        try {
            Helper::WriteLog('user-service-api', "Request Vendors: " . json_encode([$userId, $warehouseId, $shippingChannelKey, $mode]));

            $response = $this->client->request('GET', "/vendors/u/{$userId}", [
                'query' => [
                    'warehouse_id' => $warehouseId,
                    'name' => $shippingChannelKey,
                    'mode' => $mode,
                ],
            ]);
            $body = (string) $response->getBody();

            Helper::WriteLog('user-service-api', "Response Vendors: " . $body);

            $res = json_decode($body, true);

            if (empty($res) || !isset($res['data'][0]['config'])) {
                return null;
            }

            return $res['data'][0]['config'];
        } catch (ClientException $exception) {
            $message = $exception->getMessage();
            $requestBody = json_encode($exception->getRequest());
            $responseBody = $exception->getResponse()->getBody();
            Helper::WriteLog('user-service-api', "Error: {$message}, Request: {$requestBody}, Response: {$responseBody}");
            return null;
        }
    }

    public function getSpecificDiscount($userId, $warehouseId, $name, $productType, $mode, $shippingChannelKey = null)
    {
        try {
            Helper::WriteLog('user-service-api', "Request Discounts: " . json_encode([$userId, $warehouseId, $name, $productType, $mode, $shippingChannelKey]));

            $response = $this->client->request('GET', "/discounts/u/{$userId}", [
                'query' => [
                    'warehouse_id' => $warehouseId,
                    'name' => $name,
                    'product_type' => $productType,
                    'mode' => $mode,
                ],
            ]);
            $body = (string) $response->getBody();

            Helper::WriteLog('user-service-api', "Response Discounts: " . $body);

            $res = json_decode($body, true);

            if (empty($res) || !isset($res['data'][0]['config'])) {
                return null;
            }

            $res = $res['data'][0]['config'];

            if ($mode == static::MODE_DEFAULT) {
                return isset($res['value']) ? $res['value'] : null;
            }

            if ($mode == static::MODE_BY_MONTH) {
                $month = 'month_' . Carbon::now()->month;
                return isset($res[$month]) ? $res[$month] : null;
            }

            if ($mode == static::MODE_BY_VENDOR) {
                if (!$shippingChannelKey) return null;
                return isset($res[$shippingChannelKey]) ? $res[$shippingChannelKey] : null;
            }

            return null;
        } catch (ClientException $exception) {
            $message = $exception->getMessage();
            $requestBody = json_encode($exception->getRequest());
            $responseBody = $exception->getResponse()->getBody();
            Helper::WriteLog('user-service-api', "Error: {$message}, Request: {$requestBody}, Response: {$responseBody}");
            return null;
        }
    }

    public function pushUser($user)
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

    public function pushChargeDetails($details, $hasPaid)
    {
        foreach ($details as $detail) {
            $this->pushChargeDetail($detail, $hasPaid);
        }
    }

    public function pushChargeDetail($detail, $hasPaid)
    {
        try {
            Helper::WriteLog('user-service-api', "Request ChargeDetail: " . json_encode($detail));

            $name = $this->toName($detail->name);
            $identifier = null;
            $chargeable = $detail->chargeable;

            if (!$chargeable) {
                throw new LogicException("Chargeable not found.");
            }

            if ($chargeable->orderId) {
                $identifier = $chargeable->orderId;
            } elseif ($chargeable->entryId) {
                $identifier = $chargeable->orderId;
            } else {
                throw new LogicException("orderId/entryId not found.");
            }

            $response = $this->client->request('POST', '/invoices', [
                'json' => [
                    'name' => $name,
                    'mode' => 'once',
                    'warehouse_id' => $detail->warehouse_id,
                    'identifier' => $identifier,
                    'identifier_type' => $detail->chargeable_type,
                    'charged_at' => $detail->plan_paid_at,
                    'plan_amount' => $detail->plan_amount,
                    'has_paid' => $hasPaid,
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
