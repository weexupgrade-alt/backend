<?php

namespace App\Services\Internal\UserPanel;

use App\AdminUser;
use App\Commodity;
use App\Exceptions\LogicException;
use App\Helper;
use App\OutboundOrder;
use App\PutawayWarehouseCommodityBatch;
use App\ReturnOrder;
use App\Services\Business\Charge\ChargeItem;
use App\User;
use App\Warehouse;
use App\WarehouseStorage;
use Carbon\Carbon;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\ClientException;
use GuzzleHttp\Exception\GuzzleException;
use GuzzleHttp\Exception\ServerException;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Cache;

class UserPanelService
{
    protected $client;

    protected array|null $chargeNames = null;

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
    public const MODE_BY_MONTH = "by_month"; // 目前没有用到
    public const MODE_BY_VENDOR = "by_vendor";
    public const MODE_BY_CARGO = "by_cargo";

    public const NAME_VENDOR_SYS_STORAGE = "SYS_STORAGE";

    public const TYPE_COMMODITY = "commodity";
    public const TYPE_BULK_COMMODITY = "bulk_commodity";

    //大宗小包合并后用户面板折扣的product_type。合并TYPE_COMMODITY,TYPE_BULK_COMMODITY 2个常量全部替换成此常量
    public const TYPE_COMMON_COMMODITY = "common_commodity";
    public const TYPE_VIRTUAL_COMMODITY = "virtual_commodity";
    public const TYPE_RETURN_PLAN = "return_plan";

    // 折扣类型
    public const DISCOUNT_TYPE_DEFAULT = "default"; // 默认折扣
    public const DISCOUNT_TYPE_OUTBOUND_ORDER = "outbound_order"; // 一件代发
    public const DISCOUNT_TYPE_CUSTOMER_LABEL = "customer_label"; // 三方上传
    public const DISCOUNT_TYPE_BILL_TO_THIRD = "bill_to_third";// 三方直连
    public const DISCOUNT_TYPE_TRANSFER = "transfer"; // 批量中转
    public const DISCOUNT_TYPE_RETURN_ORDER = "return_order"; // 退件订单
    public const DISCOUNT_TYPE_RETURN_PLAN_STORAGE = "return_plan_storage"; // 退仓仓储
    public const DISCOUNT_TYPE_NORMAL_STORAGE = "normal_storage"; // 普通仓储

    // 计费类型
    public const CHARGE_TYPE_AT_ONCE = "at_once";
    public const CHARGE_TYPE_PERIODICALLY = "periodically";
    public const CHARGE_TYPE_MULTIPLE = "multiple";

    // 计费套餐类型
    public const PACKAGE_TYPE_INBOUND_ORDER = 'inbound_order';
    public const PACKAGE_TYPE_OUTBOUND_ORDER = 'outbound_order';
    public const PACKAGE_TYPE_RETURN_PLAN = 'return_plan';
    public const PACKAGE_TYPE_RETURN_ORDER = 'return_order';
    public const PACKAGE_TYPE_STORAGE = 'storage';
    public const PACKAGE_TYPE_DISCARD_COMMODITY = 'discard_commodity';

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

    /**
     * 整理返回用户面板中定义的product_type常量，暂时用途主要用于数据验证
     * @return string[]
     */
    public static function getUserPanelProductTypeList(): array
    {
        return [
            self::TYPE_COMMON_COMMODITY,
        ];
    }

    /**
     * 整理返回用户面板中定义的mode常量，暂时用途主要用于数据验证
     * @return string[]
     */
    public static function getUserPanelModeList(): array
    {
        return [
            self::MODE_DEFAULT,
            self::MODE_BY_MONTH,
            self::MODE_BY_VENDOR,
            self::MODE_BY_CARGO,
        ];
    }

    /**
     * 整理返回用户面板中定义的discount_type常量，暂时用途主要用于数据验证
     * @return string[]
     */
    public static function getUserPanelDiscountTypeList(): array
    {
        return [
            self::DISCOUNT_TYPE_DEFAULT,
            self::DISCOUNT_TYPE_OUTBOUND_ORDER,
            self::DISCOUNT_TYPE_CUSTOMER_LABEL,
            self::DISCOUNT_TYPE_BILL_TO_THIRD,
            self::DISCOUNT_TYPE_TRANSFER,
            self::DISCOUNT_TYPE_RETURN_ORDER,
            self::DISCOUNT_TYPE_NORMAL_STORAGE,
            self::DISCOUNT_TYPE_RETURN_PLAN_STORAGE,
        ];
    }

    /**
     * 整理返回用户面板中定义的 vendor_mode 常量，暂时用途主要用于数据验证
     * @return string[]
     */
    public static function getUserPanelVendorModeList(): array
    {
        return [
            self::NAME_SHIPPING,
            self::TYPE_COMMON_COMMODITY,
        ];
    }

    /**
     * 整理返回用户面板中定义的 package_type 常量，暂时用途主要用于数据验证
     * @return string[]
     */
    public static function getUserPanelPackageTypeList(): array
    {
        return [
            self::PACKAGE_TYPE_DISCARD_COMMODITY,
            self::PACKAGE_TYPE_INBOUND_ORDER,
            self::PACKAGE_TYPE_OUTBOUND_ORDER,
            self::PACKAGE_TYPE_RETURN_ORDER,
            self::PACKAGE_TYPE_RETURN_PLAN,
            self::PACKAGE_TYPE_STORAGE,
        ];
    }

    /**
     * 整理返回用户面板中定义的 charge_type 常量，暂时用途主要用于数据验证
     * @return string[]
     */
    public static function getUserPanelChargeTypeList(): array
    {
        return [
            self::CHARGE_TYPE_AT_ONCE,
            self::CHARGE_TYPE_MULTIPLE,
            self::CHARGE_TYPE_PERIODICALLY,
        ];
    }

    /**
     * 将数据中的空数组转换为 hash
     */
    public static function convertDataConfigArrayToHash($data, $skip = [])
    {
        if (isset($data['data']) && empty($data['data'])) {
            return $data;
        }
        if (is_array($data)) {
            if (empty($data)) {
                return (object)[];
            }
            $result = [];
            foreach ($data as $key => $value) {
                if (in_array($key, $skip)) {
                    $result[$key] = $value;
                } else {
                    $result[$key] = self::convertDataConfigArrayToHash($value, $skip);
                }
            }
            return $result;
        }
        return $data;
    }

    /**
     * 根据 model类型获取discount_type
     * @param object $model
     * @return string
     */
    public static function getDiscountTypeMap($model)
    {
        // 退件折扣
        if ($model instanceof ReturnOrder) {
            return self::DISCOUNT_TYPE_RETURN_ORDER;
        }
        // 继承 OutboundOrder 为父类的判断要在这之前
        if ($model instanceof OutboundOrder) {
            $map = [
                OutboundOrder::TYPE_OUTBOUND_ORDER => self::DISCOUNT_TYPE_OUTBOUND_ORDER,
                OutboundOrder::TYPE_CUSTOMER_LABEL => self::DISCOUNT_TYPE_CUSTOMER_LABEL,
                OutboundOrder::TYPE_BILL_TO_THIRD => self::DISCOUNT_TYPE_BILL_TO_THIRD,
                OutboundOrder::TYPE_TRANSFER => self::DISCOUNT_TYPE_TRANSFER,
            ];
            if (isset($map[$model->order_type])) {
                return $map[$model->order_type];
            }
        }
        // 大宗非转运,小包仓储,退仓储位折扣
        if ($model instanceof PutawayWarehouseCommodityBatch) {
            // 退仓储位来源类型
            if ($model->parentBatch && $model->parentBatch->source == WarehouseStorage::SOURCE_RETURN_PLAN_ENTRY) {
                return self::DISCOUNT_TYPE_RETURN_PLAN_STORAGE;
            } else {
                return self::DISCOUNT_TYPE_NORMAL_STORAGE;
            }
        }

        return self::DISCOUNT_TYPE_DEFAULT;
    }

    /**
     * 根据仓库获取币种
     * @return void
     */
    public function beforeRequestGetCurrenyForWarehouse(int $warehouseId, mixed &$data)
    {
        if (!empty($data['currency'])) {
            return;
        }

        /** @var Warehouse $warehouse */
        $warehouse = Warehouse::singleton($warehouseId);
        $data['currency'] = $warehouse->currency;
    }

    /**
     * 在去请求用户面板之前，所有请求参数加上币种相关
     * @return void
     */
    public function beforeRequestParamsHandle(string $method, mixed &$data, string $type, $isVerifyMethod = true)
    {
        // 增加多语言传参
        if (!isset($data['headers']['Accept-Language'])) {
            $data['headers']['Accept-Language'] = app()->getLocale();
        }
        // 批量处理 GET 请求类型， POST 修改数据大部分需要手动来处理,
        if ($isVerifyMethod === true) {
            if ($method !== 'GET') {
                return;
            }
        }

        // 如果在请求之前已经单独处理过币种参数，那么这里则不用管
        if (!empty($data['json']['currency']) || !empty($data['query']['currency'])) {
            return;
        }

        // 跳过自动填充币种
        if (!empty($data['json']['skipCurrencyParams']) || !empty($data['query']['skipCurrencyParams'])) {
            unset($data['json']['skipCurrencyParams']);
            unset($data['query']['skipCurrencyParams']);
            return;
        }

        switch ($type) {
            case 'HOST':
                // 拿取当前用户，
                /** @var AdminUser $adminUser */
                $adminUser = auth('admin')->user();
                $currency = $adminUser->getDefaultWarehouseCurrency();

                if ($method == 'GET') {
                    $data['query']['currency'] = $currency;
                } elseif ($method == 'POST') {
                    $data['json']['currency'] = $currency;
                }
                break;
            case 'CLIENT':
                /** @var User $user */
                $user = auth()->user();
                $currency = $user->getDefaultWarehouseCurrency();

                if ($method == 'GET') {
                    $data['query']['currency'] = $currency;
                } elseif ($method == 'POST') {
                    $data['json']['currency'] = $currency;
                }
                break;
        }
    }

    /**
     * 前端某些请求是直接和用户面板通讯的，所以这里保持原本的用户面板接口的返回数据直接传递给前端。
     * @param string $name
     * @param string $method
     * @param string $url
     * @param mixed $data
     * @param string $key
     * @param mixed|null $default
     * @return mixed
     * @throws GuzzleException
     * @throws LogicException
     */
    public function requestAuthentic(string $name, string $method, string $url, mixed $data, string $key = "data", mixed $default = null): mixed
    {
        try {
            // 记录用户面板请求动作
            $this->recordRequestAction();
            $this->beforeRequestParamsHandle($method, $data, 'HOST');
            Helper::WriteLog("user-service-api", "Request Authentic-{$name}: " . json_encode([$name, $method, $url, $data, $key, $default]));
            $response = $this->client->request($method, $url, $data);

            $body = (string)$response->getBody();
            // 不做数据解析直接返回, 如果是导出的话，直接返回body
            if ($default === 'export') {
                $logMessage = "Request Time: " . date('Y-m-d H:i:s') . " Params：" . json_encode([$name, $method, $url, $data, $key, $default]);
                $logMessage .= PHP_EOL . $body;
                Helper::WriteLog("user-service-api-export", $logMessage, 'info', -1);
                return $body;
            }
            Helper::WriteLog("user-service-api", "Response Authentic-{$name}: " . $body);
            $responseBody = json_decode($body, true);
            if (empty($responseBody['data'])) {
                $responseBody['data'] = [];
            }
            return $responseBody;
        } catch (ClientException $exception) {
            $exceptionMessage = $exception->getResponse()->getBody()->getContents();
            $requestBody = json_encode($exception->getRequest());
            $responseBody = (string)$exception->getResponse()->getBody();
            $responseBodyData = json_decode($responseBody, true);

            $message = !empty($responseBodyData['message']) ? $responseBodyData['message'] : $exceptionMessage;
            $code = !empty($responseBodyData['code']) ? $responseBodyData['code'] : '400';

            Helper::WriteLog("user-service-api", "Authentic-Error: {$message}, Request: {$requestBody}, Response: {$responseBody}");
            // 保持原汁原味的错误返回
            if ($default === 'export') {
                throw new LogicException(Helper::trans("exceptions.common.message", [
                    'message' => $message
                ]), $code, $exception);
            }
            // 将默认值穿过李，保证response返回给前端必须有code，message，data
            $responseBodyData['code'] = $code;
            $responseBodyData['message'] = $message;
            if (empty($responseBodyData['data'])) {
                $responseBodyData['data'] = [];
            }
            return $responseBodyData;
        } catch (ServerException $exception) {
            // 主要处理用户面板异常报错，在这里进行捕获
            $message = $exception->getResponse()->getBody()->getContents();
            $requestBody = json_encode($exception->getRequest());
            // 记录用户面板的异常错误
            Helper::WriteLog("user-service-api", "Authentic-Error: {$message}, Request: {$requestBody}");
            // 返回一个友好提示的错误，没必要使用系统级异常抛出去，用户面板异常报错是会推送到飞书的。
            throw new LogicException(Helper::trans('user-panel.request-authentic.service-error'), 500, $exception);
        }
    }

    public function request($name, $method, $url, $data, $key = "data", $default = null)
    {
        try {
            // 记录用户面板请求动作
            $this->recordRequestAction();
            $this->beforeRequestParamsHandle($method, $data, 'CLIENT');
            Helper::WriteLog("user-service-api", "Request {$name}: " . json_encode([$name, $method, $url, $data, $key, $default]));
            $response = $this->client->request($method, $url, $data);
            $body = (string)$response->getBody();

            if ('file' == $key) {
                Helper::WriteLog("user-service-api", "Response {$name}: " . "file");
                return $body;
            }
            Helper::WriteLog("user-service-api", "Response {$name}: " . $body);

            $res = json_decode($body, true);

            return Arr::get($res, $key, $default);
        } catch (ClientException $exception) {
            $message = $exception->getResponse()->getBody()->getContents();
            $requestBody = json_encode($exception->getRequest());
            $responseBody = (string)$exception->getResponse()->getBody();
            $res = json_decode($responseBody, true);
            if (isset($res['message'])) {
                $message = $res['message'];
            }
            // 用户面板Validation Error中的信息
            $subMessage = Arr::get($res, 'data.0.message');
            if ($subMessage !== null) {
                $message = $subMessage;
            }

            Helper::WriteLog("user-service-api", "Error: {$message}, Request: {$requestBody}, Response: {$responseBody}");

            if ($default == "throw") {
                throw new LogicException(
                    Helper::trans("exceptions.common.message", [
                        'message' => $message
                    ])
                );
            }

            return $default;
        }
    }

    public function getStatedProducts($state, $userId, $warehouseId, $productType, $compared = false)
    {
        if ($productType == Commodity::class) {
            $productType = 'commodity';
        }

        $user = User::query()->findOrFail($userId);

        $query = [
            "user_id" => $userId,
            "warehouse_id" => $warehouseId,
            "product_type" => $productType,
            'currency' => $user->getDefaultWarehouseCurrency(),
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

    public function getUsers($userIds = null, $status = null, $currency = null)
    {
        $json = [];

        if ($userIds) {
            $json["user_id"] = $userIds;
        }
        if ($status) {
            $json["status"] = $status;
        }
        if ($currency) {
            $json['currency'] = $currency;
        }

        $jsonData = [
            'json' => $json
        ];

        // 获取用户列表，如果手动选择了币种参数，那么根据选择的币种参数来
        // 如果没有选择币种参数：
        // 返回回来的用户币种数据根据当前管理员的默认仓库币种来决定
//        $this->beforeRequestParamsHandle('POST', $jsonData, 'HOST', false);
        return $this->request("Users", "POST", "/users/list", $jsonData, "data", []);
    }

    /**
     * 从用户面板获取用户信息
     * @param $userId
     * @param string $currency 新增币种信息，方便后续查找用户对应币种信息，不涉及其他逻辑变动
     * @return array|\ArrayAccess|mixed|string|null
     * @throws LogicException
     */
    public function getUser($userId, $currency = null)
    {
        /**
         * 根据用户默认仓库的币种信息来获取用户对应信息
         * 获取到的信息包含用户默认仓库对应的币种信息
         */
        if ($currency) {
            $query = [
                'query' => [
                    'currency' => $currency,
                ]
            ];
        }

        if (empty($query['query']['currency'])) {
            $query = [
                'query' => [
                    'skipCurrencyParams' => true,
                ],
            ];
//            $user = User::query()->findOrFail($userId);
//            $query = [
//                'query' => [
//                    'currency' => $user->getDefaultWarehouseCurrency()
//                ]
//            ];
        }
        return $this->request("User", "GET", "/users/{$userId}", $query, "data", []);
    }

    public function getVendorConfig($userId, $warehouseId, $name, $mode = "shipping", $path = null)
    {
        $query = [
            "warehouse_id" => $warehouseId,
            "name" => $name,
            "mode" => $mode,
        ];
        // 获取仓库对应的配置信息，那么应该以仓库对应的币种为主
        $this->beforeRequestGetCurrenyForWarehouse($warehouseId, $query);
        $config = $this->request("Vendors", "GET", "/vendors/u/{$userId}", [
            "query" => $query,
        ], "data.0.config", []);

        if ($config && $path) {
            $config = Arr::get($config, $path, null);
        }

        return $config;
    }

    /**
     *
     * 去用户面板里面拿用户的折扣数据，作为前端中转接口，直接将数据进行返回，不进行额外加工
     * @param int $userId 用户id
     * @param array $queryData 查询数据数组
     * @return mixed
     * @throws GuzzleException
     */
    public function getOneDiscountForTransfer(int $userId, array $queryData): mixed
    {
        return $this->requestAuthentic("Discounts", "GET", "/discounts/u/{$userId}", [
            'query' => $queryData,
        ]);
    }

    /**
     * 去用户面板里面保存折扣数据，作为前端中转接口，直接将数据进行返回，不进行额外加工
     * @param int $userId 用户id
     * @param array $postData 保存折扣数据
     * @return mixed
     * @throws GuzzleException
     */
    public function postDiscountSaveForTransfer(int $userId, array $postData): mixed
    {
        return $this->requestAuthentic("Discounts", "POST", "/discounts/u/{$userId}/save", [
            'json' => $postData,
        ]);
    }

    /**
     * 去用户面板里面确认折扣数据，作为前端中转接口，直接将数据进行返回，不进行额外加工
     * @param array $postData 确认折扣的数据
     * @return mixed
     * @throws GuzzleException
     */
    public function postDiscountConfirmForTransfer(array $postData): mixed
    {
        return $this->requestAuthentic("Discounts", "POST", "/discounts/confirm", [
            'json' => $postData,
        ]);
    }

    /**
     * @param array $postData
     * @return mixed
     * @throws GuzzleException
     */
    public function deleteRestDiscountForTransfer(array $postData): mixed
    {
        return $this->requestAuthentic("Discounts", "DELETE", "/discounts/reset", [
            'json' => $postData,
        ]);
    }

    /**
     * 去用户面板里面拿取渠道配置数据，作为前端中转接口，直接将数据进行返回，不进行额外加工
     * @param int $userId
     * @param array $queryData
     * @return mixed
     * @throws GuzzleException
     */
    public function getVendorsForTransfer(int $userId, array $queryData): mixed
    {
        $data = $this->requestAuthentic("Vendors", "GET", "/vendors/u/{$userId}", [
            'query' => $queryData,
        ]);
        return self::convertDataConfigArrayToHash($data);
    }

    /**
     * 去用户面板里保存渠道配置数据，作为前端中转接口，直接将数据进行返回，不进行额外加工
     * @param int $userId
     * @param array $postData
     * @return mixed
     * @throws GuzzleException
     */
    public function postVendorsSaveForTransfer(int $userId, array $postData): mixed
    {
        $data = $this->requestAuthentic("Vendors", "POST", "/vendors/u/{$userId}/save", [
            'json' => $postData,
        ]);
        return self::convertDataConfigArrayToHash($data);
    }

    /**
     * 去用户面板里面确认折扣数据，作为前端中转接口，直接将数据进行返回，不进行额外加工
     * @param array $postData 确认折扣的数据
     * @return mixed
     * @throws GuzzleException
     */
    public function postVendorsConfirmForTransfer(array $postData): mixed
    {
        $data = $this->requestAuthentic("Vendors", "POST", "/vendors/confirm", [
            'json' => $postData,
        ]);
        return self::convertDataConfigArrayToHash($data);
    }

    /**
     * 去用户面板里面确认折扣数据，作为前端中转接口，直接将数据进行返回，不进行额外加工
     * @param array $postData 确认折扣的数据
     * @return mixed
     * @throws GuzzleException
     */
    public function postVendorsResetForTransfer(array $postData): mixed
    {
        return $this->requestAuthentic("Vendors", "POST", "/vendors/reset", [
            'json' => $postData,
        ]);
    }

    /**
     * 去用户面板里获取产品配置数据，作为前端中转接口，直接将数据进行返回，不进行额外加工
     * @param int $userId
     * @param array $queryData
     * @return mixed
     * @throws GuzzleException
     */
    public function getProductsForTransfer(int $userId, array $queryData): mixed
    {
        return $this->requestAuthentic("Products", "GET", "/products/u/{$userId}", [
            'query' => $queryData,
        ]);
    }

    /**
     * 去用户面板里保存产品配置数据，作为前端中转接口，直接将数据进行返回，不进行额外加工
     * @param int $userId
     * @param array $postData
     * @return mixed
     * @throws GuzzleException
     */
    public function postProductsSaveForTransfer(int $userId, array $postData): mixed
    {
        return $this->requestAuthentic("Products", "POST", "/products/u/{$userId}/save", [
            'json' => $postData,
        ]);
    }

    /**
     * 获取用户的考核参数，作为前端中转接口，直接将数据进行返回，不进行额外加工
     * @param int $userId
     * @param array $queryData
     * @return mixed
     * @throws GuzzleException
     */
    public function getDiscountTestsForTransfer(int $userId, array $queryData): mixed
    {
        return $this->requestAuthentic("DiscountTests", "GET", "/discount_tests/u/{$userId}", [
            'query' => $queryData,
        ]);
    }

    /**
     * 保存用户的考核参数，作为前端中转接口，直接将数据进行返回，不进行额外加工
     * @param int $userId
     * @param array $postData
     * @return mixed
     * @throws GuzzleException
     * @throws LogicException
     */
    public function postSaveDiscountTestsForTransfer(int $userId, array $postData): mixed
    {
        return $this->requestAuthentic("DiscountTests", "POST", "/discount_tests/u/{$userId}/save", [
            'json' => $postData
        ]);
    }

    /**
     * 去用户面板里确认考核参数，作为前端中转接口，直接将数据进行返回，不进行额外加工
     * @param array $postData
     * @return mixed
     * @throws GuzzleException
     */
    public function postConfirmDiscountTestsForTransfer(array $postData): mixed
    {
        return $this->requestAuthentic("DiscountTests", "POST", "/discount_tests/confirm", [
            'json' => $postData,
        ]);
    }

    /**
     * 去用户面板里获取账期配置，作为前端中转接口，直接将数据进行返回，不进行额外加工
     * @param int $userId
     * @return mixed
     * @throws GuzzleException
     */
    public function getUsersForTransfer(int $userId): mixed
    {
        $queryData = [
            'query' => [
                'skipCurrencyParams' => true,
            ],
        ];

        return $this->requestAuthentic("Users", "GET", "/users/{$userId}", $queryData);
    }

    /**
     * 去用户面板里保存账期配置，作为前端中转接口，直接将数据进行返回，不进行额外加工
     * @param int $userId
     * @param array $postData
     * @return mixed
     * @throws GuzzleException
     */
    public function saveUsersForTransfer(int $userId, array $postData): mixed
    {
        $data = [
            'json' => $postData,
        ];
        return $this->requestAuthentic("Users", "POST", "/users/{$userId}/save", $data);
    }

    /**
     * 去用户面板里导出账单的数据，作为前端中转接口，直接将数据进行返回，不进行额外加工
     * @param mixed $uuid
     * @return mixed
     * @throws GuzzleException
     */
    public function postExportInvoicesForTransfer(mixed $uuid): mixed
    {
        return $this->requestAuthentic("Invoices", "POST", "/invoices/{$uuid}/export", []);
    }

    /**
     * 去用户面板里获取账单列表，作为前端中转接口，直接将数据进行返回，不进行额外加工
     * @param array $queryData
     * @return mixed
     * @throws GuzzleException
     */
    public function getInvoicesToBillsForTransfer(array $queryData): mixed
    {
        return $this->requestAuthentic("Invoices", "GET", "/invoices/to_bills", [
            'query' => $queryData
        ]);
    }


    /**
     * 账单批量查询
     * 接口说明：
     * https://app.apifox.com/project/873221/apis/api-99112647
     * @param array $postData
     * @return mixed
     * @throws GuzzleException
     * @throws LogicException
     */
    public function postInvoicesListsForTransfer(array $postData): mixed
    {
        return $this->requestAuthentic('Invoices', "POST", "/invoices/identifiers", [
            'json' => $this->identifierTypeOldToMapsRelation($postData)
        ]);
    }

    /**
     * 去用户面板里获取用户流水，作为前端中转接口，直接将数据进行返回，不进行额外加工
     * @param array $queryData
     * @return mixed
     * @throws GuzzleException
     */
    public function getStatementsForTransfer(array $queryData): mixed
    {
        return $this->requestAuthentic("Statements", "GET", "/statements", [
            'query' => $queryData
        ]);
    }

    /**
     * 去用户面板里获取导出用户流水数据，作为前端中转接口，直接将数据进行返回，不进行额外加工
     * @param array $postData
     * @return mixed
     * @throws GuzzleException
     */
    public function postExportStatementsForTransfer(array $postData): mixed
    {
        Helper::deprecatedLog("postExportStatementsForTransfer");
        $jsonData = [
            'json' => $postData
        ];
        $this->beforeRequestParamsHandle('POST', $jsonData, 'HOST', false);
        return $this->requestAuthentic("Statements", "POST", "/statements/export", $jsonData, 'data', 'export');
    }

    /**
     * 去用户面板里获取计费套餐，作为前端中转接口，直接将数据进行返回，不进行额外加工
     * @param array $queryData
     * @return mixed
     * @throws GuzzleException
     */
    public function getChargePackagesForTransfer(array $queryData): mixed
    {
        $data = $this->requestAuthentic("ChargePackages", "GET", "/charge_packages", [
            'query' => $queryData
        ]);
        return self::convertDataConfigArrayToHash($data, ['depends_on']);
    }

    /**
     * 去用户面板里存储计费套餐数据，作为前端中转接口，直接将数据进行返回，不进行额外加工
     * @param array $postData
     * @return mixed
     * @throws GuzzleException
     */
    public function postChargePackagesForTransfer(array $postData): mixed
    {
        $jsonData = [
            'json' => self::convertDataConfigArrayToHash($postData, ['depends_on'])
        ];
        return $this->requestAuthentic("ChargePackages", "POST", "/charge_packages/save", $jsonData);
    }

    /**
     * 去用户面板里获取计费项目，作为前端中转接口，直接将数据进行返回，不进行额外加工
     * @param array $queryData
     * @return mixed
     * @throws GuzzleException
     */
    public function getChargeItemsForTransfer(array $queryData): mixed
    {
        $data = $this->requestAuthentic("ChargeItems", "GET", "/charge_items", [
            'query' => $queryData
        ]);
        return self::convertDataConfigArrayToHash($data, ['depends_on']);
    }

    /**
     * 去用户面板里创建计费项目数据，作为前端中转接口，直接将数据进行返回，不进行额外加工
     * @param array $postData
     * @return mixed
     * @throws GuzzleException
     */
    public function postChargeItemsForTransfer(array $postData): mixed
    {
        $jsonData = [
            'json' => self::convertDataConfigArrayToHash($postData, ['depends_on'])
        ];
        return $this->requestAuthentic("ChargeItems", "POST", "/charge_items/create", $jsonData);
    }

    /**
     * 去用户面板里更新计费项目数据，作为前端中转接口，直接将数据进行返回，不进行额外加工
     * @param array $postData
     * @return mixed
     * @throws GuzzleException
     */
    public function updateChargeItemsForTransfer(array $postData): mixed
    {
        $jsonData = [
            'json' => self::convertDataConfigArrayToHash($postData, ['depends_on'])
        ];
        return $this->requestAuthentic("ChargeItems", "PUT", "/charge_items/update", $jsonData);
    }

    /**
     * 去用户面板里删除计费项目数据，作为前端中转接口，直接将数据进行返回，不进行额外加工
     * @param array $postData
     * @return mixed
     * @throws GuzzleException
     */
    public function deleteChargeItemsForTransfer(array $postData): mixed
    {
        $jsonData = [
            'json' => $postData
        ];
        return $this->requestAuthentic("ChargeItems", "DELETE", "/charge_items/reset", $jsonData);
    }

    /**
     * 去用户面板里获取动态的模板，作为前端中转接口，直接将数据进行返回，不进行额外加工
     * @param $vendorType
     * @param $name
     * @return mixed
     * @throws GuzzleException
     */
    public function getVendorsTemplateForTransfer($vendorType, $name): mixed
    {
        return $this->requestAuthentic("Vendors", "GET", "/vendors/{$vendorType}/{$name}", [], 'data', 'export');
    }

    /**
     * 去用户面板获取卡车费用， 作为前端中转接口，直接将数据进行返回，不进行额外加工
     * @param int $userId
     * @param array $queryData
     * @return mixed
     * @throws GuzzleException
     */
    public function getTruckChargeForTransfer(int $userId, array $queryData): mixed
    {
        return $this->requestAuthentic("TruckCharge", "GET", "/truck_charges/u/{$userId}", [
            'query' => $queryData
        ]);
    }

    /**
     * 去用户面板保存卡车费用， 作为前端中转接口，直接将数据进行返回，不进行额外加工
     * @param int $userId
     * @param array $postData
     * @return mixed
     * @throws GuzzleException
     */
    public function postTruckChargeForTransfer(int $userId, array $postData): mixed
    {
        return $this->requestAuthentic("TruckCharge", "POST", "/truck_charges/u/{$userId}/save", [
            'json' => $postData
        ]);
    }

    /**
     * @param $userId
     * @param $warehouseId
     * @param $name
     * @param $discountType
     * @param $productType
     * @param $mode
     * @return array|\ArrayAccess|mixed|string|null
     * @throws LogicException
     * @wuhuaji : 一个函数应当只做一件事，getOneDiscount 函数因为还有额外的处理逻辑
     * 所以这里提出一个 getDiscount 函数，只从面板中获取某一个折扣。
     * 使得 从面板获取得的折扣，存在复用的可能。
     */
    public function getDiscount($userId, $warehouseId, $discountType, $name, $productType, $mode): mixed
    {
        $query = [
            "warehouse_id" => $warehouseId,
            "discount_type" => $discountType,
            "name" => $name,
            "product_type" => $productType,
            "mode" => $mode,
        ];
        // 获取仓库对应的配置信息，那么应该以仓库对应的币种为主
        $this->beforeRequestGetCurrenyForWarehouse($warehouseId, $query);

        $discount = $this->request("Discounts", "GET", "/discounts/u/{$userId}", [
            "query" => $query,
        ], "data.0.config", null);
        return $discount;
    }

    public function getOneDiscount($userId, $warehouseId, $discountType, $name, $productType, $mode, $path = null)
    {
        $discount = $this->getDiscount($userId, $warehouseId, $discountType, $name, $productType, $mode);

        $result = null;
        if ($discount) {
            if ($mode == static::MODE_DEFAULT) {
                $result = isset($discount["value"]) ? $discount["value"] : null;
            }

            if ($mode == static::MODE_BY_MONTH) {
                $month = "month_" . Carbon::now("UTC")->month;
                $result = isset($discount[$month]) ? $discount[$month] : null;
            }

            // vendor: {"ZIPTO_EXP": "0.8", "ZIPTO_EXP_PLUS": "0.8"}
            // cargo: {"T25": {"0_30": 0.8}}
            if ($path && ($mode == static::MODE_BY_VENDOR || $mode == static::MODE_BY_CARGO)) {
                $result = Arr::get($discount, $path, null);
            }
        }

        return $result;
    }

    public function pushCommodityHandleDiscounts08($userId)
    {
        // 创建用户时触发，IL1仓库一件代发处理费折扣0.8
        $warehouseIds = Warehouse::where("code", "IL1")->pluck("id");

        foreach ($warehouseIds as $warehouseId) {
            $discount = $this->request("Discount", "POST", "/discounts/u/{$userId}/save", [
                "json" => [
                    "warehouse_id" => $warehouseId,
                    "name" => self::NAME_HANDLE,
                    "discount_type" => self::DISCOUNT_TYPE_OUTBOUND_ORDER,
                    "product_type" => self::TYPE_COMMON_COMMODITY,
                    "mode" => self::MODE_DEFAULT,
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
        $query = [
            "warehouse_id" => $warehouseId,
            "mode" => $mode,
            "name" => "commodity",
        ];
        // 获取仓库对应的配置信息，那么应该以仓库对应的币种为主
        $this->beforeRequestGetCurrenyForWarehouse($warehouseId, $query);

        $product = $this->request("Products", "GET", "/products/u/{$userId}", [
            "query" => $query,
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
        $request = $this->request("User", "POST", "/users/{$userid}/update_info", [
            "json" => [
                "status" => $status,
            ],
        ]);
        // 如果更新成功，接口会返回用户的信息，在这里同步更新主服务的用户状态
        if ($request && isset($request['status']) && $request['status'] == $status) {
            /** @var User $user */
            $user = User::find($userid);
            $user->state = $status;
            $user->save();
        }
        return $request;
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
        $code = $this->request("User", "POST", "/users", [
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
        ], 'code', 'throw');
        // 用户面板创建完成后再设置折扣
        if ($code != 200) {
            // https://github.com/zipto/backend-app/issues/3029
            // 若返回不是200，有可能用户面板对传参校验有问题，需要抛出异常中断后续数据操作
            throw new LogicException(Helper::trans('user-panel.push-user.init-failed'));
        }
        //创建用户时不触发，IL1仓库一件代发处理费折扣0.8  => https://github.com/zipto/backend-app/issues/5288
        //$this->pushCommodityHandleDiscounts08($user->id);
    }

    public function pay($user, $warehouseId, $mode, $details, $amount, $currency, $orderId = null, $tracking = null, $remark = null, $meta = null, $forceCost = false)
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
                "force_cost" => $forceCost,
                "currency" => $currency,
            ],
        ], 'data', 'throw');
    }

    public function charge($user, $amount, $currency, $isOnline = true, $orderId = null, $remark = null, $meta = null)
    {
        return $this->request("User Charge", "POST", "/users/{$user->id}/charge", [
            "json" => [
                "amount" => $amount,
                "order_id" => $orderId,
                "remark" => $remark,
                "meta" => $meta,
                "is_online" => $isOnline,
                'currency' => $currency
            ],
        ], 'data', 'throw');
    }

    /**
     * @return array
     * @todo wxh
     *    因为：表和模型进行了改名，导致模型名变更。计费流水为了兼容旧数据，传递给用户面板的数据都使用旧模型名称
     *    identifier_type字段临时映射关系，保留传递到用户面板的参数还是使用旧值
     *    后续用户面板所有数据处理完成后，则此函数可以废弃
     */
    public static function identifierTypeOldToMapsRelation(array $queryData): array
    {
        //2024-12-01不做兼容，直接返回
        return $queryData;
        /**
         * @var array $mapsRelation
         * identifier_type映射关系 ['新模型命名空间'=>'旧模型命名空间']
         */
        /*$mapsRelation = [
            'App\WarehouseStorageHistory' => 'App\StorageHistory',
            'App\PutawayWarehouseCommodityBatch' => 'App\WarehousesPutCommodityBatch',
            'App\InboundOrder' => 'App\WarehouseEntry',
            'App\WarehouseStorageBoxCommodity' => 'App\WarehousesStorageCommodity',
        ];
        if (isset($queryData['identifier_type']) && isset($mapsRelation[$queryData['identifier_type']])) {
            $queryData['identifier_type'] = $mapsRelation[$queryData['identifier_type']];
        }
        return $queryData;*/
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

            $invoices[] = $this->identifierTypeOldToMapsRelation([
                "name" => $this->toName($detail->name),
                "plan_amount" => round($detail->plan_amount, 2),
                "charged_at" => Carbon::now("UTC"),
                "identifier_type" => $detail->chargeable_type,
                "identifier" => (string)$detail->chargeable_id,
                "mode" => $mode,
            ]);
        }

        return $invoices;
    }

    public function getStatements($query)
    {
        return $this->request('statements', 'GET', '/statements', ['query' => $query], 'file', 'throw');
    }

    public function statementsExport($query)
    {
        Helper::deprecatedLog("statementsExport");
        $data = ['query' => $query];
        $this->beforeRequestParamsHandle('POST', $data, 'CLIENT', false);
        return $this->request('statements', 'POST', '/statements/export', $data, 'file', 'throw');
    }

    public function getBills($query)
    {
        return $this->request('invoices-bills', 'GET', '/invoices/to_bills', ['query' => $query], 'file', 'throw');
    }

    public function invoicesExportByUuid($bill_uuid)
    {
        return $this->request('invoices-bills', 'POST', '/invoices/' . $bill_uuid . '/export', [], 'file', 'throw');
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
        if ($this->chargeNames) {
            return $this->chargeNames;
        }

        $chargeNames = Cache::get('charge_names');

        if (!$chargeNames) {
            $chargeNames = $this->request("charge_names", "get", "/charge_names", [
                'query' => [
                    'currency' => Warehouse::CURRENCY_USD,
                ]
            ], 'data', 'throw');
            Cache::put('charge_names', $chargeNames, now()->addHours(24));
        }

        $this->chargeNames = $chargeNames;
        return $chargeNames;
    }

    public function getChargeNameToEngMap()
    {
        $chargeMap = Cache::get('charge_names_map');
        if (!$chargeMap) {
            $chargeNames = $this->getChargeNames();
            foreach ($chargeNames as $chargeItem) {
                $chargeMap[$chargeItem['chinese_name']] = $chargeItem['name'];
            }
            Cache::put('charge_names_map', $chargeMap, now()->addHours(24));
        }
        return $chargeMap;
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

    /**
     * 用户面板记录请求动作
     * @return void
     */
    public function recordRequestAction(): void
    {
        // @codingStandardsIgnoreStart
        $trace = debug_backtrace(DEBUG_BACKTRACE_PROVIDE_OBJECT, 4);

        $message = '';

        // 记录三级的请求链路
        /** @phpstan-ignore-next-line */
        if (isset($trace[1]) && !empty($trace[1])) {
            $class0 = $trace[1]['class'];
            $method0 = $trace[1]['function'];
            $message .= '当前请求类：' . $class0 . '：' . $method0 . '()；';

            if (isset($trace[3]) && !empty($trace[2])) {
                $class1 = $trace[2]['class'];
                $method1 = $trace[2]['function'];
                $message .= '上一级请求类：' . $class1 . '：' . $method1 . '()；';
            }

            /** @phpstan-ignore-next-line */
            if (isset($trace[3]) && !empty($trace[3])) {
                $class2 = $trace[3]['class'];
                $method2 = $trace[3]['function'];
                $message .= '上一级请求类：' . $class2 . '：' . $method2 . '()；';
            }

            Helper::writeLog('user-panel-request', $message);
            // @codingStandardsIgnoreEnd
        }
    }

    /**
     * 用户面板请求计费套餐
     * @param string $packageName 计费套餐名称
     * @param string $packageType 计费套餐类型
     * @param string $chargeType 计费类型
     * @param string $currency 币种
     * @param int $userId 用户id
     * @param int $warehouseId 仓库id
     * @param array $extraParam 计费需要的额外参数
     * @param bool $withMeta 返回计费中包含的Meta
     */
    public function getChargePackages($packageName, $packageType, $chargeType, $currency, $userId, $warehouseId, $extraParam = [], $withMeta = false)
    {
        $common = [
            'package_name' => $packageName,
            'package_type' => $packageType,
            'charge_type' => $chargeType,
            'currency' => $currency,
            'user_id' => $userId,
            'warehouse_id' => $warehouseId,
        ];
        $data = array_merge($common, $extraParam);

        $packageTable = $this->request('ChargePackages', 'POST', '/charge_packages/get_charges', ['json' => $data], 'data', 'throw');

        // 将获取的列表型价格表转换为 ChargeItem 集合
        $priceTable = [];
        $metaData = [];
        foreach ($packageTable as $price) {
            $chargeItem = new ChargeItem($price['name'], $price['base'], ['discount' => $price['discount']], [], $price['meta']);
            $metaData = array_merge($metaData, array_filter($price['meta'])); // 过滤空参数后合并
            if ($chargeItem->base() > 0) { // 过滤价格为 0 的数据
                $priceTable[] = $chargeItem;
            }
        }
        if ($withMeta) {
            return ['price_table' => $priceTable,'meta_data' => $metaData];
        }

        return $priceTable;
    }

    public function surcharge($transaction_id, $user_id, $details, $amount, $currency, $remark = null, $meta = null)
    {
        return $this->request("Surcharge", "POST", "/financial_transactions/surcharge", [
            "json" => [
                "transaction_id" => $transaction_id,
                "user_id" => $user_id,
                "charge_items" => $details,
                "amount" => $amount,
                "remark" => $remark,
                "meta" => $meta,
                "currency" => $currency,
            ],
        ], 'data', 'throw');
    }

    public function refund($transaction_id, $user_id, $refund_type, $statements, $amount, $currency, $remark = null, $meta = null)
    {
        return $this->request("Refund", "POST", "/financial_transactions/refund", [
            "json" => [
                "transaction_id" => $transaction_id,
                "user_id" => $user_id,
                "refund_type" => $refund_type,
                "statements" => $statements,
                "amount" => $amount,
                "remark" => $remark,
                "meta" => $meta,
                "currency" => $currency,
            ],
        ], 'data', 'throw');
    }

    public function virtualRecharge($transaction_id, $user_id, $plan_charged_at, $amount, $currency, $remark = null, $meta = null)
    {
        return $this->request("Virtual Recharge", "POST", "/financial_transactions/virtual_recharge", [
            "json" => [
                "transaction_id" => $transaction_id,
                "user_id" => $user_id,
                "plan_charged_at" => $plan_charged_at,
                "amount" => $amount,
                "remark" => $remark,
                "meta" => $meta,
                "currency" => $currency,
            ],
        ], 'data', 'throw');
    }

    public function getSurchargeNames()
    {
        return $this->request("getSurchargeNames", "GET", "/financial_transactions/charge_names", [
            'query' => [
                'language' => app()->getLocale(),
                'currency' => Warehouse::CURRENCY_USD
            ]
        ], 'data', 'throw');
    }
}
