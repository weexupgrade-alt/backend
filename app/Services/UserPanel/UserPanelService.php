<?php

namespace App\Services\UserPanel;

use App\Helper;
use Carbon\Carbon;
use App\BulkCommodity;
use App\Commodity;
use App\Exceptions\LogicException;
use App\Warehouse;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\ClientException;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Cache;

class UserPanelService
{
    protected $client;

    public const CHARGE_MODE_ONCE = 'once';
    public const CHARGE_MODE_CYCLE = 'cycle';
    public const CHARGE_MODE_MUTI = 'muti';

    public const NAME_SHIPPING = "shipping";
    public const NAME_HANDLE = "handle";
    public const NAME_PACKING = "packing";
    public const NAME_STORAGE = "storage";
    public const NAME_TRANSPORT_STORAGE = "transport_storage";
    public const NAME_STORAGE_BUSY_SEASON_ADDTION = "storage_busy_season_addtion";
    public const NAME_CHANGE_BARCODE = "change_barcode";
    public const NAME_PICKUP_SELF = "pickup_self";
    public const NAME_LIVE_UNLOADING = "live_unloading";

    public const MODE_DEFAULT = "default";
    public const MODE_BY_MONTH = "by_month";
    public const MODE_BY_VENDOR = "by_vendor";
    public const MODE_BY_CARGO = "by_cargo";

    public const NAME_VENDOR_SYS_STORAGE = "SYS_STORAGE";

    public const TYPE_COMMODITY = "commodity";
    public const TYPE_VIRTUAL_COMMODITY = "virtual_commodity";
    public const TYPE_BULK_COMMODITY = "bulk_commodity";

    public const KEY_PRODUCT_ACTIVE_MAX = "active_max";
    public const KEY_PRODUCT_HAS_BATTERY = "has_battery";
    public const KEY_PRODUCT_TO_COMMODITY = "tranform_to_commodity";
    public const KEY_PRODUCT_TO_BULK_COMMODITY = "tranform_to_bulk_commodity";

    public function __construct()
    {
        $this->client = new Client([
            "base_uri" => config("services.userpanel.server_uri")
        ]);
    }

    public function request($name, $method, $url, $data, $key = "data", $default = null)
    {
        try {
            Helper::WriteLog("user-service-api", "Request {$name}: " . json_encode([$name, $method, $url, $data, $key, $default]));
            $response = $this->client->request($method, $url, $data);
            $body = (string)$response->getBody();
            Helper::WriteLog("user-service-api", "Response {$name}: " . $body);

            if ('file' == $key) {
                return $body;
            }

            $res = json_decode($body, true);

            return Arr::get($res, $key, $default);
        } catch (ClientException $exception) {
            $message = $exception->getMessage();
            $requestBody = json_encode($exception->getRequest());
            $responseBody = (string)$exception->getResponse()->getBody();
            Helper::WriteLog("user-service-api", "Error: {$message}, Request: {$requestBody}, Response: {$responseBody}");

            if ($default == "throw") {
                $res = json_decode($responseBody, true);
                if (isset($res['message'])) {
                    $message = $res['message'];
                }
                throw new LogicException($message);
            }

            return $default;
        }
    }

    public function getStatedProducts($state, $userId, $warehouseId, $productType, $compared = false)
    {
        if ($productType == Commodity::class) {
            $productType = 'commodity';
        } elseif ($productType == BulkCommodity::class) {
            $productType = 'bulk_commodity';
        }

        $query = [
            "user_id" => $userId,
            "warehouse_id" => $warehouseId,
            "product_type" => $productType,
        ];

        if ($state == "active" && $compared) {
            $query["compare_max"] = true;
        }

        return $this->request(strtoupper($state) . " Products", "GET", "/products/{$state}", [
            "query" => $query
        ], "data", []);
    }

    public function hasMaxActiveProducts($userId, $warehouseId, $productType)
    {
        return $this->getStatedProducts("active", $userId, $warehouseId, $productType, true);
    }

    public function getUsers($userIds = null, $status = null)
    {
        $json = [];

        if ($userIds) {
            $json["user_id"] = $userIds;
        }
        if ($status) {
            $json["status"] = $status;
        }

        return $this->request("Users", "POST", "/users/list", [
            "json" => $json,
        ], "data", []);
    }

    public function getUser($userId)
    {
        return $this->request("User", "GET", "/users/{$userId}", [], "data", []);
    }

    public function getVendorConfig($userId, $warehouseId, $name, $mode = "shipping", $path = null)
    {
        $config = $this->request("Vendors", "GET", "/vendors/u/{$userId}", [
            "query" => [
                "warehouse_id" => $warehouseId,
                "name" => $name,
                "mode" => $mode,
            ],
        ], "data.0.config", []);

        if ($config && $path) {
            $config = Arr::get($config, $path, null);
        }

        return $config;
    }

    public function getOneDiscount($userId, $warehouseId, $name, $productType, $mode, $path = null)
    {
        $discount = $this->request("Discounts", "GET", "/discounts/u/{$userId}", [
            "query" => [
                "warehouse_id" => $warehouseId,
                "name" => $name,
                "product_type" => $productType,
                "mode" => $mode,
            ],
        ], "data.0.config", null);

        if ($discount) {
            if ($mode == static::MODE_DEFAULT) {
                return isset($discount["value"]) ? $discount["value"] : null;
            }

            if ($mode == static::MODE_BY_MONTH) {
                $month = "month_" . Carbon::now("UTC")->month;
                return isset($discount[$month]) ? $discount[$month] : null;
            }

            // vendor: {"ZIPTO_EXP": "0.8", "ZIPTO_EXP_PLUS": "0.8"}
            // cargo: {"T25": {"0_30": 0.8}}
            if ($mode == static::MODE_BY_VENDOR || $mode == static::MODE_BY_CARGO) {
                if (!$path) {
                    return null;
                }
                return Arr::get($discount, $path, null);
            }
        }

        return null;
    }

    public function pushCommodityHandleDiscounts08($userId)
    {
        // 创建用户时触发，IL1仓库小包处理费折扣0.8
        $warehouseIds = Warehouse::where("code", "IL1")->pluck("id");

        foreach ($warehouseIds as $warehouseId) {
            $discount = $this->request("Discount", "POST", "/discounts/u/{$userId}/save", [
                "json" => [
                    "warehouse_id" => $warehouseId,
                    "name" => "handle",
                    "product_type" => "commodity",
                    "mode" => "default",
                    "config_draft" => [
                        "value" => 0.8
                    ],
                ],
            ]);
            if ($discount) {
                $this->request("Discount", "POST", "/discounts/confirm", [
                    "json" => [
                        "verify_status" => "confirm",
                        "discount_id" => $discount["id"],
                        "remark" => "CREATED USER INIT COMMODITY HANDLE DISCOUNTS",
                    ],
                ]);
            }
        }
    }

    public function getOneProduct($userId, $warehouseId, $mode, $key = null)
    {
        $product = $this->request("Products", "GET", "/products/u/{$userId}", [
            "query" => [
                "warehouse_id" => $warehouseId,
                "mode" => $mode,
                "name" => "commodity",
            ],
        ], "data.0.config", null);

        if ($product) {
            if ($key == static::KEY_PRODUCT_ACTIVE_MAX && isset($product[static::KEY_PRODUCT_ACTIVE_MAX])) {
                return $product[static::KEY_PRODUCT_ACTIVE_MAX];
            }

            if ($key == static::KEY_PRODUCT_HAS_BATTERY && isset($product[static::KEY_PRODUCT_HAS_BATTERY])) {
                return !!$product[static::KEY_PRODUCT_HAS_BATTERY];
            }

            if ($key == static::KEY_PRODUCT_TO_COMMODITY && isset($product[static::KEY_PRODUCT_TO_COMMODITY])) {
                return !!$product[static::KEY_PRODUCT_TO_COMMODITY];
            }

            if ($key == static::KEY_PRODUCT_TO_BULK_COMMODITY && isset($product[static::KEY_PRODUCT_TO_BULK_COMMODITY])) {
                return !!$product[static::KEY_PRODUCT_TO_BULK_COMMODITY];
            }
        }

        return null;
    }

    public function writeProductLog($user, $warehouseId, $productId, $productType, $action, $meta = null)
    {
        return $this->request("Products", "POST", "/products/writelog", [
            "json" => [
                "user_id" => $user->id,
                "warehouse_id" => $warehouseId,
                "product_id" => $productId,
                "product_type" => $productType,
                "action" => $action,
                "meta" => $meta,
            ],
        ]);
    }

    public function changeUserStatus($userid, $status)
    {
        return $this->request("User", "POST", "/users/{$userid}/update_info", [
            "json" => [
                "status" => $status,
            ],
        ]);
    }

    public function updateUserInfo($userid, $email)
    {
        return $this->request("User", "POST", "/users/{$userid}/update_info", [
            "json" => [
                "email" => $email,
            ],
        ]);
    }

    public function pushUser($user)
    {
        $this->request("User", "POST", "/users", [
            "json" => [
                "id" => $user->id,
                "username" => $user->username,
                "email" => $user->email,
                // 用户初始化一律0信用0账期；余额会在同步账单时扣减；
                "balance" => 0,
                "credit" => 0,
                "bill_term" => 0,
                "bill_term_type" => "cycled",
                "latest_billed_at" => Carbon::now("UTC")->startOfDay(),
                "status" => $user->state == "disabled" ? ($user->state ?: "unsubmit") : "active",
            ],
        ]);
        $this->pushCommodityHandleDiscounts08($user->id);
    }

    public function pay($user, $warehouseId, $mode, $details, $amount, $orderId = null, $tracking = null, $remark = null, $meta = null, $forceCost = false)
    {
        return $this->request("User Pay", "POST", "/users/{$user->id}/pay", [
            "json" => [
                "details" => $this->toInvoices($details, $mode),
                "warehouse_id" => $warehouseId,
                "amount" => $amount,
                "order_id" => $orderId,
                "tracking_number" => "" . $tracking,
                "remark" => $remark,
                "meta" => $meta,
                "force_cost" => $forceCost
            ],
        ], 'data', 'throw');
    }

    public function charge($user, $amount, $isOnline = true, $orderId = null, $remark = null, $meta = null)
    {
        return $this->request("User Charge", "POST", "/users/{$user->id}/charge", [
            "json" => [
                "amount" => $amount,
                "order_id" => $orderId,
                "remark" => $remark,
                "meta" => $meta,
                "is_online" => $isOnline,
            ],
        ], 'data', 'throw');
    }

    private function toInvoices($details, $mode)
    {
        $invoices = [];

        foreach ($details as $detail) {
            $planAmount = is_array($detail) ? $detail['plan_amount'] : $detail->plan_amount;
            if ($planAmount == 0) { // 如果是0就不生成invoice
                continue;
            }
            if (is_array($detail)) {
                $invoices[] = $detail;
                continue;
            }

            $invoices[] = [
                "name" => $this->toName($detail->name),
                "plan_amount" => round($detail->plan_amount, 2),
                "charged_at" => Carbon::now("UTC"),
                "identifier_type" => $detail->chargeable_type,
                "identifier" => (string)$detail->chargeable_id,
                "mode" => $mode,
            ];
        }

        return $invoices;
    }

    public function getStatements($query)
    {
        return $this->request('statements', 'GET', '/statements', ['query' => $query], 'file');
    }

    public function statementsExport($query)
    {
        return $this->request('statements', 'POST', '/statements/export', ['query' => $query], 'file');
    }

    public function getBills($query)
    {
        return $this->request('invoices-bills', 'GET', '/invoices/to_bills', ['query' => $query], 'file');
    }

    public function invoicesExportByUuid($bill_uuid)
    {
        return $this->request('invoices-bills', 'POST', '/invoices/' . $bill_uuid . '/export', [], 'file');
    }

    public function toName($name)
    {
        $chargeNames = self::getChargeNames();
        $chargeName = Arr::first($chargeNames, function ($value) use ($name) {
            return $name == ($value['chinese_name'] ?? null);
        });

        return $chargeName['name'] ?? null;
    }

    public function getChargeNames()
    {
        $chargeNames = Cache::get('charge_names');

        if (!$chargeNames) {
            $chargeNames = $this->request("charge_names", "get", "/charge_names", [], 'data', 'throw');
            Cache::put('charge_names', $chargeNames);
        }

        return $chargeNames;
    }
    public function getTruckChargesWithDefault($defaultItems, $userId, $warehouseId, $mode, $dockPiers = null)
    {
        $configItems = $this->request("TruckCharges", "GET", "/truck_charges/u/{$userId}", [
            "query" => [
                "warehouse_id" => $warehouseId,
                "dock_piers" => $dockPiers,
                "mode" => $mode,
            ],
        ], 'data', []);
        foreach ($configItems as $configItem) {
            $price = round(array_get($configItem, 'config.value'), 2);
            if ($price > 0) {
                foreach ($defaultItems as &$defaultItem) {
                    if ($defaultItem['name'] == $configItem['name']) {
                        $defaultItem['price'] = $price;
                    }
                }
            }
        }
        return $defaultItems;
    }
}
