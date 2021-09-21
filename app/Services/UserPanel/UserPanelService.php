<?php

namespace App\Services\UserPanel;

use App\Exceptions\ChargeException;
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

    public function getUsers($userIds)
    {
        try {
            Helper::WriteLog('user-service-api', "Request Users: " . json_encode([$userIds]));

            $response = $this->client->request('POST', "/users/list", [
                'json' => [
                    'user_id' => $userIds
                ],
            ]);
            $body = (string) $response->getBody();

            Helper::WriteLog('user-service-api', "Response Users: " . $body);

            $res = json_decode($body, true);

            if (empty($res) || !isset($res['data'])) {
                return [];
            }

            return $res['data'];
        } catch (ClientException $exception) {
            $message = $exception->getMessage();
            $requestBody = json_encode($exception->getRequest());
            $responseBody = $exception->getResponse()->getBody();
            Helper::WriteLog('user-service-api', "Error: {$message}, Request: {$requestBody}, Response: {$responseBody}");
            return [];
        }
    }

    public function getUser($userId)
    {
        try {
            Helper::WriteLog('user-service-api', "Request User: " . json_encode([$userId]));

            $response = $this->client->request('GET', "/users/{$userId}", []);
            $body = (string) $response->getBody();

            Helper::WriteLog('user-service-api', "Response User: " . $body);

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
                return [];
            }

            return $res['data'][0]['config'];
        } catch (ClientException $exception) {
            $message = $exception->getMessage();
            $requestBody = json_encode($exception->getRequest());
            $responseBody = $exception->getResponse()->getBody();
            Helper::WriteLog('user-service-api', "Error: {$message}, Request: {$requestBody}, Response: {$responseBody}");
            return [];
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
                $month = 'month_' . Carbon::now('UTC')->month;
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
                    'balance' => $user->balance ?: 0,
                    'credit' => $user->credit ?: 0,
                    'latest_billed_at' => Carbon::now('UTC')->startOfDay(),
                    'bill_term' => 1,
                    'bill_term_type' => 'monthly',
                    'status' => $user->state == 'disabled' ? ($user->state ?: 'unsubmit') : 'active',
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

            throw new ChargeException($exception->getMessage());
        }
    }

    public function pushInvoice($name, $mode, $warehouseId, $userId, $identifier, $identifierType, $amount, $requestUUID, $direction = 'out')
    {
        try {
            Helper::WriteLog('user-service-api', "Request Invoice: " . json_encode([
                $name, $mode, $warehouseId, $userId, $identifier, $identifierType, $amount, $direction
            ]));

            $response = $this->client->request('POST', "/invoices", [
                'json' => [
                    'name' => $name,
                    'mode' => $mode,
                    'warehouse_id' => $warehouseId,
                    'user_id' => $userId,
                    'identifier' => $identifier,
                    'identifier_type' => $identifierType,
                    'charged_at' => Carbon::now('UTC'),
                    'direction' => $direction,
                    'plan_amount' => $amount,
                    'request_uuid' => $requestUUID,
                ],
            ]);
            $body = (string) $response->getBody();

            Helper::WriteLog('user-service-api', "Response Invoice: " . $body);
            return $body;
        } catch (ClientException $exception) {
            $message = $exception->getMessage();
            $requestBody = json_encode($exception->getRequest());
            $responseBody = $exception->getResponse()->getBody();
            Helper::WriteLog('user-service-api', "Error: {$message}, Request: {$requestBody}, Response: {$responseBody}");

            throw new ChargeException($exception->getMessage());
        }
    }

    public function pay($user, $warehouseId, $mode, $details, $statementId, $amount, $orderId = null, $remark = null, $meta = null, $forceCost = false)
    {
        try {
            Helper::WriteLog('user-service-api', "Request User Pay: " . json_encode([
                $user, $details, $statementId, $amount, $orderId, $remark, $meta, $forceCost
            ]));

            $response = $this->client->request('POST', "/users/{$user->id}/pay", [
                'json' => [
                    'details' => $this->toInvoices($details, $mode),
                    'statement_id' => $statementId,
                    'warehouse_id' => $warehouseId,
                    'amount' => $amount,
                    'order_id' => $orderId,
                    'remark' => $remark,
                    'meta' => $meta,
                    'force_cost' => $forceCost
                ],
            ]);
            $body = (string) $response->getBody();

            Helper::WriteLog('user-service-api', "Response User Pay: " . $body);
            return $body;
        } catch (ClientException $exception) {
            $message = $exception->getMessage();
            $requestBody = json_encode($exception->getRequest());
            $responseBody = $exception->getResponse()->getBody();
            Helper::WriteLog('user-service-api', "Error: {$message}, Request: {$requestBody}, Response: {$responseBody}");

            // 客户余额和信用额度不足，无法扣费，客户余额为：{$balance} ，信用额度：{$credit}，尝试扣款金额：{$amount}
            throw new ChargeException($exception->getMessage());
        }
    }

    public function charge($user, $statementId, $amount, $isOnline = true, $orderId = null, $remark = null, $meta = null)
    {
        try {
            Helper::WriteLog('user-service-api', "Request User Charge: " . json_encode([
                $user, $statementId, $amount, $orderId, $remark, $meta
            ]));

            $response = $this->client->request('POST', "/users/{$user->id}/charge", [
                'json' => [
                    'statement_id' => $statementId,
                    'amount' => $amount,
                    'order_id' => $orderId,
                    'remark' => $remark,
                    'meta' => $meta,
                    'is_online' => $isOnline,
                ],
            ]);
            $body = (string) $response->getBody();

            Helper::WriteLog('user-service-api', "Response User Charge: " . $body);
            return $body;
        } catch (ClientException $exception) {
            $message = $exception->getMessage();
            $requestBody = json_encode($exception->getRequest());
            $responseBody = $exception->getResponse()->getBody();
            Helper::WriteLog('user-service-api', "Error: {$message}, Request: {$requestBody}, Response: {$responseBody}");

            throw new ChargeException($exception->getMessage());
        }
    }

    private function toInvoices($details, $mode)
    {
        $invoices = [];

        foreach ($details as $detail) {
            $invoices[] = [
                "name" => $this->toName($detail->name),
                "plan_amount" => $detail->plan_amount,
                "charged_at" => Carbon::now('UTC'),
                "identifier_type" => $detail->chargeable_type,
                "identifier" => (string)$detail->chargeable_id,
                "mode" => $mode,
            ];
        }

        return $invoices;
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
