<?php

namespace App\Services\Business\ThirdpartyLogicServices\Service\SfExpress\Tools;

use App\Exceptions\LogicException;
use App\Helper;
use App\Http\Controllers\Api\SfExpress\SfExpressController;
use App\Services\Global\SnowflakeService;
use App\Services\Internal\Notify\Feishu;
use App\User;
use App\Warehouse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Route;
use Imagick;
use ImagickException;
use ImagickPixel;
use SimpleXMLElement;
use Spatie\ArrayToXml\ArrayToXml;
use Throwable;

class SfTools
{
    public static array $warehouseCodeMap = [
        'Zipto_IL1' => 'IL1',
        'Zipto_CA1' => 'CA1',
        'Zipto_NC1' => 'NC1',
        'Zipto_TX1' => 'TX1',
        // 添加更多映射关系
    ];

    public static array $keepAliveUser = [];

    // 顺丰用户单客户端操作限制：仅允许在指定路由下进行入库单和出库单的创建与删除
    public static array $sfAllowedOperations = [
        'create' => ['sf.inbound-order-store', 'sf.order-create-with-label'],
        'delete' => ['sf.inbound-order-cancel', 'sf.order-cancel'],
    ];

    /**
     * @desc 检查用户是否被禁用
     *
     * @param  int  $userId
     *
     * @return bool
     */
    public static function checkUserDisabled(int $userId): bool
    {
        $user = User::find($userId);
        return !$user || $user->isDisabled() || (!in_array($user->id, self::$keepAliveUser) && $user->isLimited());
    }


    /**
     * @desc 获取仓库信息
     *
     * @param  string  $warehouseCode
     *
     * @return Warehouse
     * @throws LogicException|Throwable
     */
    public static function getWarehouse(string $warehouseCode): Warehouse
    {
        $code = self::mapWarehouseCode($warehouseCode);
        $warehouse = Warehouse::where(['code' => $code, 'active' => true])->first();
        throw_if(!$warehouse, LogicException::class, 'Warehouse not found or inactive: ' . $code);
        return $warehouse;
    }


    /**
     * @desc 映射仓库代码（忽略大小写）
     *
     * @param  string  $warehouseCode
     *
     * @return string
     * @throws LogicException|Throwable
     */
    public static function mapWarehouseCode(string $warehouseCode): string
    {
        // 忽略大小写查找仓库编码
        foreach (self::$warehouseCodeMap as $key => $code) {
            if (strcasecmp($key, $warehouseCode) === 0) {
                return $code;
            }
        }
        throw new LogicException('No mapped warehouse code for: ' . $warehouseCode);
    }


    /**
     * @desc 反向映射仓库代码
     *
     * @param  string  $mappedCode
     *
     * @return string
     */
    public static function reverseMapWarehouseCode(string $mappedCode): string
    {
        $flippedMap = array_flip(self::$warehouseCodeMap);
        return $flippedMap[$mappedCode] ?? $mappedCode;
    }


    /**
     * @desc 检查大宗三方上传物流渠道是否支持
     *
     * @param  string  $warehouseCode
     * @param  string  $logistic
     *
     * @return bool
     */
    public static function checkBulkSupportLogisticsProduct(string $warehouseCode, string $logistic): bool
    {
        $config = config('sf_express.sf_supported_bulk_shipping_channels');
        $lowercaseArray = array_map('strtolower', $config[$warehouseCode] ?? []);
        return isset($config[$warehouseCode]) && in_array(strtolower($logistic), $lowercaseArray);
    }


    /**
     * @desc 检查仓库代码是否支持
     *
     * @param  string  $warehouseCode
     *
     * @return bool
     */
    public static function checkSupportWarehouseCode(string $warehouseCode): bool
    {
        return in_array($warehouseCode, config('sf_express.supported_warehouses'));
    }

    /**
     * 重量转换
     *
     * @param  mixed  $weight
     *
     * @return float
     */
    public static function transferWeight(mixed $weight): float
    {
        // 校验参数，非数字时返回0
        if (!is_numeric($weight)) {
            return 0.0;
        }
        // 为0时直接返回0
        if (floatval($weight) == 0.0) {
            return 0.0;
        }
        // 顺丰要求重量单位是kg，转换并保留三位小数
        return (float)number_format(((float)$weight / 1000), 3, '.', '');
    }

    /**
     * @desc 处理sf-label图片旋转&&缩放
     *
     * @param  string  $base64Image
     * @param  int     $rotate
     * @param  int     $newWidth
     * @param  int     $newHeight
     *
     * @return string
     * @throws ImagickException
     */
    public static function resizeAndRotatePdfImage(string $base64Image, int $rotate, int $newWidth, int $newHeight): string
    {
        $rotate = -intval($rotate);
        // 去除base64头部
        if (str_contains($base64Image, ',')) {
            $base64Image = substr(strstr($base64Image, ','), 1);
        }
        // 替换空格
        $base64Image = str_replace(' ', '+', $base64Image);
        $imageData = base64_decode($base64Image);
        $imagick = app(Imagick::class);
        // 设置固定分辨率 防止图片旋转后变模糊
        $imagick->setResolution(300, 300);
        $imagick->readImageBlob($imageData);
        // 不设置背景色
        $backgroundColor = new ImagickPixel('none');
        $imagick->rotateImage($backgroundColor, $rotate);
        // 调整图片尺寸 FILTER_LANCZOS 设置图片缩放质量
        $imagick->resizeImage($newWidth, $newHeight, Imagick::FILTER_LANCZOS, 1);
        // 设置图片质量
        $imagick->setImageCompressionQuality(100);
        $resizedAndRotatedImage = base64_encode($imagick->getImageBlob());
        $imagick->clear();
        $imagick->destroy();

        return $resizedAndRotatedImage;
    }

    /**
     * 获取顺丰电子面单图片的Base64编码，并进行旋转和缩放处理。
     *
     * @param  string  $labelUrl  顺丰电子面单图片的URL地址
     *
     * @return string  处理后的Base64编码图片数据
     * @throws LogicException 如果下载失败或文件类型不支持
     */
    public static function getSfLabelImageBase64(string $labelUrl): string
    {
        // 获取图片base64
        $pdfData = Helper::curl($labelUrl, false, false, true);
        if ($pdfData === false) {
            Feishu::sendNotifyText('sf_label_image_url 下载失败，原地址' . $labelUrl, Feishu::LEVEL_ERROR, [Feishu::TAG_TIMEOUT]);
            throw new LogicException('Sf label image download failed: ' . $labelUrl);
        }
        $base64Data = base64_encode($pdfData);
        // 查看文件类型，
        $extension = Helper::getBase64Extension($base64Data);
        if (!in_array($extension, ['png', 'jpg', 'pdf'])) {
            throw new LogicException('Sf label image unsupported file type: ' . $extension);
        }
        return $base64Data;
        // TODO: 顺丰电子面单图片不需要旋转和缩放，暂时注释掉
        // return self::resizeAndRotatePdfImage($base64Data, 0, 1200, 1800);
    }


    /**
     * @desc 返回错误响应
     *
     * @param  string  $routeName
     * @param  array   $error
     * @param  string  $extraMessage
     *
     * @return Response|JsonResponse|RedirectResponse
     */
    public static function errorResponse(string $routeName, array $error, string $extraMessage = ''): Response|JsonResponse|RedirectResponse
    {
        $xml = SfTools::arrayToXml(self::baseErrorResponseStructure($routeName, $error, $extraMessage));

        return response($xml)->header('Content-Type', 'application/xml');
    }

    /**
     * 基础错误响应结构。
     *
     * @param  string  $routeName     路由名称，用于确定服务名称
     * @param  array   $error         错误信息数组，包含 'code' 和 'message' 键
     * @param  string  $extraMessage  可选的额外错误信息，将附加在主错误信息后
     *
     * @return array 适用于 SfTools::arrayToXml 的数组结构
     */
    public static function baseErrorResponseStructure(string $routeName, array $error, string $extraMessage = ''): array
    {
        return [
            'Response' => [
                '_attr' => [
                    'service' => SfExpressController::getServiceNameByRoute($routeName),
                    'lang'    => 'en_US'
                ],
                'Head'  => 'ERR',
                'Error' => [
                    '_attr' => ['code' => $error['code']],
                    '_text' => $error['message'] . ($extraMessage ? " ($extraMessage)" : '')
                ]
            ]
        ];
    }

    /**
     * @desc 获取在sf配置的仓库ID
     * @return array
     */
    public static function getConfigWarehouseIds(): array
    {
        static $warehouseIdsCache = null;
        if (!$warehouseIdsCache) {
            $warehouseIdsCache = Warehouse::whereIn('code', config('sf_express.supported_warehouses'))
                ->where('active', true)
                ->pluck('id')
                ->toArray();
        }
        return $warehouseIdsCache;
    }

    /**
     * 获取顺丰用户 ID，根据当前环境返回测试或生产 ID。
     *
     * @return int 顺丰用户 ID
     */
    public static function getSfUserId(): int
    {
        return config('sf_express.env') !== 'production' ? config('sf_express.test.user_id') : config('sf_express.prod.user_id');
    }

    /**
     * 获取顺丰系统编码，根据当前环境返回测试或生产编码。
     *
     * @return string 顺丰系统编码
     */
    public static function getSfSysCode(): string
    {
        return config('sf_express.env') !== 'production' ? config('sf_express.test.sys_code') : config('sf_express.prod.sys_code');
    }

    /**
     * 获取顺丰接入编码，根据当前环境返回测试或生产编码。
     *
     * @return string 顺丰接入编码
     */
    public static function getSfAccessCode(): string
    {
        return config('sf_express.env') !== 'production' ? config('sf_express.test.access_code') : config('sf_express.prod.access_code');
    }

    /**
     * 获取顺丰校验码，根据当前环境返回测试或生产校验码。
     *
     * @return string 顺丰校验码
     */
    public static function getSfCheckWord(): string
    {
        return config('sf_express.env') !== 'production' ? config('sf_express.test.check_word') : config('sf_express.prod.check_word');
    }

    /**
     * 获取顺丰签名key，根据当前环境返回测试或生产顺丰签名key。
     *
     * @return string 顺丰签名key
     */
    public static function getSignKey(): string
    {
        return config('sf_express.env') !== 'production' ? config('sf_express.test.sign_key') : config('sf_express.prod.sign_key');
    }

    /**
     * 生成全局唯一的事务 ID。
     *
     * 该 ID 可用于顺丰接口中的 TransactionId 字段，确保每次请求的唯一性以防止重复处理。
     *
     * @return string 全局唯一事务 ID
     */
    public static function makeUniqueTransactionId(): string
    {
        return SnowflakeService::getInstance()->getRequestId();
    }


    /**
     * 生成签名。
     *
     * 签名算法：base64( md5( logistics_interface + 签名密钥, true ) )
     * 其中，logistics_interface 是原始的 XML 字符串（未经 URL 编码），签名密钥根据环境选择。
     * 最终结果需要进行 URL 编码。
     *
     * @param  string  $logisticsInterface  原始的 XML 字符串（未经 URL 编码）
     *
     * @return string URL 编码后的签名字符串
     */
    public static function makeSign(string $logisticsInterface): string
    {
        // TODO: URL 编码问题待定
        $str = $logisticsInterface . self::getSignKey();
        return base64_encode(md5($str, true));
    }


    /**
     * 验证签名。
     *
     * @param  string  $logisticsInterface  原始的 XML 字符串（未经 URL 编码）
     * @param  string  $dataDigest          来自请求的签名字符串（URL 编码后的）
     *
     * @return bool 签名是否匹配
     */
    public static function checkSign(string $logisticsInterface, string $dataDigest): bool
    {
        // TODO: URL 编码问题待定
        return $dataDigest === self::makeSign($logisticsInterface);
    }


    /**
     * 将 XML 字符串或 SimpleXMLElement 转为 PHP 数组。
     *
     * 特性：
     * - 保留属性（默认使用 _attr 作为键），包括命名空间属性（键名形如 prefix:name）
     * - 节点文本内容使用 _text 作为键（当存在属性或子节点时）
     * - 支持重复节点自动组成索引数组
     * - 自闭合/空节点会返回空字符串或空数组，具体由 has children/attributes 决定
     * - 安全：禁用外部实体加载
     * - 兼容命名空间：会收集默认命名空间及带前缀命名空间下的子节点与属性。
     *
     * @param  SimpleXMLElement|string  $xml      XML 字符串或 SimpleXMLElement
     * @param  array                    $options  可选项：
     *                                            - 'attr_key' => '_attr'  属性键名
     *                                            - 'text_key' => '_text'  文本键名
     *                                            - 'always_array' => []   这些标签名始终以数组形式呈现
     *
     * @return array
     * @throws LogicException
     *
     * 使用示例（包含命名空间属性/子节点）：
     * <Body xsi:type="canghaiSkuSendRequestBodyDTO" xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance">
     *   <DownloadOmsItemRequest>...</DownloadOmsItemRequest>
     * </Body>
     * 转换后：
     * [
     *   'Body' => [
     *     '_attr' => ['xsi:type' => 'canghaiSkuSendRequestBodyDTO'],
     *     'DownloadOmsItemRequest' => [...]
     *   ]
     * ]
     */
    public static function xmlToArray(SimpleXMLElement|string $xml, array $options = []): array
    {
        $attrKey = $options['attr_key'] ?? '_attr';
        $textKey = $options['text_key'] ?? '_text';
        $alwaysArray = array_flip($options['always_array'] ?? []);

        if ($xml instanceof SimpleXMLElement) {
            $root = $xml;
        } else {
            $useInternalErrors = libxml_use_internal_errors(true);
            try {
                $root = simplexml_load_string($xml, 'SimpleXMLElement', LIBXML_NOERROR | LIBXML_NOWARNING | LIBXML_NONET);
            } finally {
                libxml_use_internal_errors($useInternalErrors);
            }
            if ($root === false) {
                throw new LogicException('The provided string is not a valid XML format');
            }
        }

        $convert = function (SimpleXMLElement $element) use (&$convert, $attrKey, $textKey, $alwaysArray) {
            $result = [];

            // 处理属性（包含命名空间属性，键名为 prefix:name）
            $attributes = [];
            // 无命名空间的属性
            foreach ($element->attributes() as $name => $value) {
                $attributes[$name] = (string)$value;
            }
            // 命名空间属性，使用前缀标注
            $nsList = $element->getNamespaces(true) ?: [];
            foreach ($nsList as $prefix => $nsUri) {
                foreach ($element->attributes($nsUri) as $name => $value) {
                    $key = ($prefix ? $prefix . ':' : '') . $name;
                    $attributes[$key] = (string)$value;
                }
            }
            /** @psalm-suppress RedundantCondition */
            if (!empty($attributes)) {
                $result[$attrKey] = $attributes;
            }

            // 统计子节点（包含默认命名空间与带前缀命名空间的子节点）
            $children = [];
            // 无命名空间的子节点
            foreach ($element->children() as $child) {
                $children[] = $child;
            }
            // 命名空间的子节点
            $nsList = $element->getNamespaces(true) ?: [];
            foreach ($nsList as $prefix => $nsUri) {
                foreach ($element->children($nsUri) as $child) {
                    $children[] = $child;
                }
            }
            /** @psalm-suppress RedundantCondition */
            if (!empty($children)) {
                // 有子节点：按标签分组
                $grouped = [];
                foreach ($children as $child) {
                    $name = $child->getName();
                    $grouped[$name][] = $convert($child);
                }
                foreach ($grouped as $name => $items) {
                    // 如果标签在 always_array 中，或数量>1，则保持为数组
                    if (isset($alwaysArray[$name]) || count($items) > 1) {
                        $result[$name] = $items;
                    } else {
                        $result[$name] = $items[0];
                    }
                }
            }

            // 处理文本内容
            $text = trim((string)$element);
            $hasText = $text !== '';
            /** @psalm-suppress RedundantCondition */
            $hasMeta = !empty($attributes) || !empty($children);

            if ($hasText && $hasMeta) {
                // 同时存在属性/子节点与文本内容
                $result[$textKey] = $text;
            }

            if ($hasText && !$hasMeta) {
                // 只有纯文本
                return $text;
            }

            if (!$hasText && !$hasMeta) {
                // 空节点（无属性、无子节点、无文本）
                return '';
            }

            return $result;
        };

        // 最外层返回包含根标签名的数组结构
        return [
            $root->getName() => $convert($root)
        ];
    }


    /**
     * 将数组转换为 XML 字符串，基于 spatie/array-to-xml。
     *
     * 约定：
     * - 属性键使用 '_attr'（将自动转换为 Spatie 的 '_attributes'）
     * - 文本值键使用 '_text'（将自动转换为 Spatie 的 '_value'）
     * - 当顶层数组仅包含一个键（如 'Request' 或 'Response'）时，会自动将其作为根元素名
     * - 重复节点请按 Spatie 规则提供：'Items' => ['Item' => [ [..], [..] ]]
     *
     * 使用示例：
     *
     * // 响应 XML（OK）
     * SfTools::arrayToXml([
     *   'Response' => [
     *     '_attr' => ['service' => 'DOWNLOAD_ITEM_SERVICE'],
     *     'Head' => 'OK',
     *     'Body' => [
     *       'DownloadOmsItemResponse' => [
     *         'AcceptedTransactions' => 1,
     *         'RejectedTransactions' => 0,
     *         'Message' => 'SKU success: 1 fail: 0',
     *         'Items' => [
     *           'Item' => [
     *             [
     *               'TransactionId' => '1744163736731_135447098_66442',
     *               'Result' => 1
     *             ]
     *           ]
     *         ]
     *       ]
     *     ]
     *   ]
     * ]);
     *
     * // 异常响应（ERR）
     * SfTools::arrayToXml([
     *   'Response' => [
     *     '_attr' => ['service' => 'DOWNLOAD_ITEM_SERVICE'],
     *     'Head' => 'ERR',
     *     'Error' => [
     *       '_attr' => ['code' => '0****'],
     *       '_text' => '系统异常（错误详细信息）'
     *     ]
     *   ]
     * ]);
     *
     * // 请求 XML
     * SfTools::arrayToXml([
     *   'Request' => [
     *     '_attr' => ['service' => 'UPLOAD_ITEM_SERVICE', 'lang' => 'zh-CN'],
     *     'Head' => [
     *       'AccessCode' => '接入编码',
     *       'Checkword' => '校验码'
     *     ],
     *     'Body' => [
     *       'UploadOmsItemRequest' => [
     *         'SysCode' => 'WMS系统编码',
     *         'Items' => [
     *           'Item' => [
     *             [
     *               'TransactionId' => '事务ID，去重用',
     *               'CompanyCode' => '货主编码',
     *               'SkuNo' => '商品编码'
     *               // ... 其他字段照常追加
     *             ]
     *           ]
     *         ]
     *       ]
     *     ]
     *   ]
     * ]);
     *
     * @param  array  $data     输入数组（可包含 '_attr' 与 '_text'）
     * @param  array  $root     可选：['rootElementName' => 'Request', 'attributes' => ['service' => '...']]
     *                          若传入空数组且 $data 仅有一个顶层键，则自动取该键为根元素名。
     * @param  array  $options  可选项：
     *                          - 'encoding' => 'UTF-8'
     *                          - 'replace_spaces' => false 是否将键名中的空格替换为下划线
     *                          - 'xml_version' => '1.0'
     *
     * @return string XML 字符串（包含 XML 声明）
     */
    public static function arrayToXml(array $data, array $root = [], array $options = []): string
    {
        $encoding = $options['encoding'] ?? 'UTF-8';
        $replaceSpaces = $options['replace_spaces'] ?? false;
        $xmlVersion = $options['xml_version'] ?? '1.0';

        // 将自定义键规范化为 Spatie 识别的键
        $normalize = function ($node) use (&$normalize) {
            if (is_array($node)) {
                $result = [];
                foreach ($node as $k => $v) {
                    if ($k === '_attr' || $k === '@attributes') {
                        $result['_attributes'] = $normalize($v);
                    } elseif ($k === '_text' || $k === '@value') {
                        $result['_value'] = $v; // 文本值保持原样
                    } else {
                        $result[$k] = $normalize($v);
                    }
                }
                return $result;
            }
            return $node;
        };

        $rootElementName = $root['rootElementName'] ?? null;
        $rootAttributes = $root['attributes'] ?? [];

        // 自动根名：当 data 只有一个顶层键
        if (!$rootElementName && count($data) === 1) {
            $keys = array_keys($data);
            $rootElementName = $keys[0];
            $data = $data[$rootElementName];
        }

        // 规范化数组键
        $normalized = $normalize($data);

        // 若传入了 root attributes，则与 normalized 根级别的 _attributes 合并
        if (!empty($rootAttributes)) {
            if (!is_array($normalized)) {
                $normalized = ['_value' => $normalized];
            }
            $normalized['_attributes'] = array_merge($normalized['_attributes'] ?? [], $rootAttributes);
        }

        // 使用 Spatie 转换
        // 注：convert 的签名允许设置 encoding 与 xmlVersion
        return ArrayToXml::convert(
            $normalized,
            $rootElementName ?? 'root',
            $replaceSpaces,
            $encoding,
            $xmlVersion
        );
    }

    /**
     * 检查顺丰用户单，不允许客户端删除以及新增
     *
     * @param $userId
     * @param string $operation
     * @return bool
     * @throws LogicException
     */
    public static function checkSfUserRestriction($userId, string $operation): bool
    {
        if ($userId != SfTools::getSfUserId()) {
            return false;
        }

        $currentRoute = Route::currentRouteName();

        // 检查是否在允许的操作路由列表中
        $allowedRoutes = self::$sfAllowedOperations[$operation] ?? [];
        if (!empty($allowedRoutes) && !in_array($currentRoute, $allowedRoutes)) {
            $messages = [
                'create' => Helper::trans('create-by-sf-user.invalid-order-type'),
                'delete' => Helper::trans('delete-by-sf-user.invalid-order-type')
            ];
            $message =  $messages[$operation] ?? Helper::trans('update-by-sf-user.invalid-order-type');
            throw new LogicException($message);
        }
        return true;
    }
}
