<?php

namespace App\Services\Business\ThirdpartyLogicServices\Service\Temu\Tools;

use App\Exceptions\LogicException;
use App\Helper;
use App\Http\Controllers\Api\Temu\TemuController;
use App\User;
use App\Warehouse;
use DomainException;
use Exception;
use Firebase\JWT\BeforeValidException;
use Firebase\JWT\ExpiredException;
use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use Firebase\JWT\SignatureInvalidException;
use Illuminate\Http\Request;
use InvalidArgumentException;
use UnexpectedValueException;

class TemuTools
{
    public static array $keepAliveUser = [];

    /**
     * @desc 检查用户是否被禁用
     * @param string $userId
     * @param string $routeName
     * @param Request $request
     * @return array
     */
    public static function checkUserDisabled(string $userId, string $routeName, Request $request): array
    {
        $user = User::where('id', $userId)->first();
        $isDisabledOrLimited = $user->isDisabled() || (!in_array($user->id, self::$keepAliveUser) && $user->isLimited());
        $isOrderRoute = in_array($routeName, ['temu.warehouse.order.create', 'temu.order.cancel', 'temu.warehouse.order.create.with.label']);

        if ($isDisabledOrLimited) {
            $response = [
                'success' => false,
                'errorCode' => TemuController::USER_DISABLED_OR_OVERDUE['code'],
                'errorMsg' => TemuController::USER_DISABLED_OR_OVERDUE['msg'],
                'result' => $isOrderRoute ? [
                    'batchOrderNo' => $request->input('batchOrderNo'),
                    'orderStatus' => $routeName === 'temu.order.cancel' ? 70 : 99
                ] : null,
                'serverTime' => time()
            ];
            return ['disabled' => true, 'response' => $response];
        }
        return ['disabled' => false, 'response' => []];
    }


    /**
     * @desc 生成异步任务ID
     * @return string
     */
    public static function makeUniqueJobId(): string
    {
        return uniqid(date('YmdHis'));
    }


    /**
     * @desc 获取仓库配置的物流渠道
     * @param string $warehouseCode
     * @return array
     */
    public static function getConfigShippingChannelKeys(string $warehouseCode): array
    {
        $temuSupport = config('temu.supported_shipping_channels');
        return $temuSupport[$warehouseCode] ?? [];
    }

    /**
     * @desc 校验签名
     * @param array $data
     * @return bool
     */
    public static function checkSign(array $data): bool
    {
        return self::signRequest($data) === $data['sign'];
    }


    /**
     * @desc 生成签名
     * @param array $data
     * @return string
     */
    public static function makeSign(array $data): string
    {
        return self::signRequest($data);
    }


    /**
     * @desc 添加请求公共参数
     * @param array $data
     * @param string $type
     * @return array
     */
    public static function addRequestCommonParams(array $data, string $type): array
    {
        $data['type'] = $type;
        $data['client_id'] = config('temu.env') !== 'production' ? config('temu.test.client_id') : config('temu.prod.client_id');
        $data['target_client_id'] = config('temu.env') !== 'production' ? config('temu.test.target_client_id') : config('temu.prod.target_client_id');
        $data['timestamp'] = time();
        $data['data_type'] = 'JSON';
        $data['sign'] = self::makeSign($data);

        return $data;
    }


    /**
     * @desc 获取出库单订单号
     *
     * @param  string  $input
     *
     * @return string
     * whj-notice: 出入库日志备注将不再写入前缀，后面这里可以去掉
     */
    // public static function convertOrderNumber(string $input): string
    // {
    //     // 使用正则表达式去除前缀
    //     return preg_replace('/^(订单号：|出库单单号：)/', '', $input);
    // }


    /**
     * @desc 生成货主token
     * @param string $userId
     * @return string
     */
    public static function makeToken(string $userId): string
    {
        $key = config('temu.auth_key');

        $payload = [
            'iss' => request()->getHost(),
            'aud' => request()->getHost(),
            'iat' => time(),
            'nbf' => time(),
            'exp' => time() + 3600 * 24 * 365 * 100,
            'data' => [
                'user_id' => $userId
            ]
        ];

        return JWT::encode($payload, $key, 'HS256');
    }


    /**
     * @desc 检查token
     * @param string $token
     * @return array
     */
    public static function checkToken(string $token): array
    {
        $authKey = config('temu.auth_key');
        try {
            $decoded = JWT::decode($token, new Key($authKey, 'HS256'));
            return ['auth' => true, 'message' => 'success', 'data' => $decoded];
        } catch (InvalidArgumentException $e) {
            return ['auth' => false, 'message' => 'Authorize InvalidArgument'];
        } catch (DomainException $e) {
            return ['auth' => false, 'message' => 'Authorize Domain'];
        } catch (SignatureInvalidException $e) {
            return ['auth' => false, 'message' => 'Authorize Signature'];
        } catch (BeforeValidException $e) {
            return ['auth' => false, 'message' => 'Authorize Not Ready'];
        } catch (ExpiredException $e) {
            return ['auth' => false, 'message' => 'Authorize Expire'];
        } catch (UnexpectedValueException $e) {
            return ['auth' => false, 'message' => 'Authorize Wrong'];
        }
    }


    /**
     * 获取费用名称映射
     * @param String $key key,name,chinese_name
     * @param String $val key,name,chinese_name
     * @return array
     */
    public static function getChargeNamesMapping(string $key = 'key', string $val = 'chinese_name'): array
    {
        $chargeNames = (array)app('user_panel')->getChargeNames();
        $data = [];
        foreach ($chargeNames as $chargeName) {
            $data[$chargeName[$key]] = $chargeName[$val];
        }
        return $data;
    }

    /**
     * @desc 获取仓库信息
     * @param string $warehouseCode
     * @return Warehouse
     * @throws LogicException
     */
    public static function getWarehouse(string $warehouseCode): Warehouse
    {
        if (!$warehouseCode) {
            throw new LogicException(Helper::trans('temu-tools.get-warehouse.empty-warehouse-code'));
        }
        $warehouse = Warehouse::where(['code' => $warehouseCode, 'active' => true])->first();
        if (!$warehouse) {
            throw new LogicException(Helper::trans('temu-tools.get-warehouse.warehouse-not-found'));
        }
        return $warehouse;
    }

    /**
     * @desc 获取在temu配置的仓库ID
     * @return array
     */
    public static function getConfigWarehouseIds(): array
    {
        static $warehouseIdsCache = null;
        if (!$warehouseIdsCache) {
            $warehouseIdsCache = Warehouse::whereIn('code', config('temu.supported_warehouses'))
                ->where('active', true)
                ->pluck('id')
                ->toArray();
        }
        return $warehouseIdsCache;
    }

    /**
     * @desc 检查仓库代码是否支持
     * @param string $warehouseCode
     * @return bool
     */
    public static function checkSupportWarehouseCode(string $warehouseCode): bool
    {
        return in_array($warehouseCode, config('temu.supported_warehouses'));
    }


    /**
     * @desc 检查物流渠道是否支持
     * @param string $warehouseCode
     * @param string $logistic
     * @return bool
     */
    public static function checkSupportLogisticsProduct(string $warehouseCode, string $logistic): bool
    {
        $config = config('temu.supported_shipping_channels');
        return isset($config[$warehouseCode]) && in_array($logistic, $config[$warehouseCode]);
    }


    /**
     * @desc 检查大宗三方上传物流渠道是否支持
     * @param string $warehouseCode
     * @param string $logistic
     * @return bool
     */
    public static function checkBulkSupportLogisticsProduct(string $warehouseCode, string $logistic): bool
    {
        $config = config('temu.supported_bulk_shipping_channels');
        $lowercaseArray = array_map('strtolower', $config[$warehouseCode] ?? []);
        return isset($config[$warehouseCode]) && in_array(strtolower($logistic), $lowercaseArray);
    }


    /**
     * @desc 获取缓存时间
     * 只针对于商品信息接口
     * @return int
     */
    public static function getConfigCacheTime(): int
    {
        static $cacheTime = 0;
        if (!$cacheTime) {
            $cacheTime = config('temu.env') !== 'production' ? config('temu.test.cache_expire') : config('temu.prod.cache_expire');
        }
        return $cacheTime;
    }


    /**
     * @desc 签名
     * @param array $data
     * @return string
     */
    public static function signRequest(array $data): string
    {

        unset($data['sign']);           // 去除sign参数
        $secretKey = config('temu.env') !== 'production' ? config('temu.test.app_secret') : config('temu.prod.app_secret');
        $sortedParams = self::sortParams($data);
        $signSource = self::buildSignSource($sortedParams, $secretKey);

        return strtoupper(self::md5($signSource));
    }


    /**
     * @desc RSA加密
     * @param string $content
     * @return string
     * @throws Exception
     */
    public static function encryption(string $content): string
    {
        $publicKey = file_get_contents(app_path('Services/Business/ThirdpartyLogicServices/Service/Temu/Secret/rsa_public_key.pem'));
        if (!$publicKey) {
            throw new Exception('Public key not found');
        }


        $keyResource = openssl_pkey_get_public($publicKey);
        if (!$keyResource) {
            throw new Exception('Invalid public key');
        }

        $encrypted = '';
        $result = openssl_public_encrypt($content, $encrypted, $keyResource, OPENSSL_PKCS1_PADDING);

        if (!$result) {
            throw new Exception('Encryption failed');
        }

        return base64_encode($encrypted);
    }


    /**
     * @desc 获取变更的order_sn列表
     * @param array $splitOrderList
     * @return array
     */
    public static function getChangedOrderSn(array $splitOrderList): array
    {
        return collect($splitOrderList)
            ->flatMap(fn($items) => collect($items)->pluck('orderSn'))
            ->unique()
            ->values()
            ->all();
    }

    /**
     * @desc 获取 splitOrderList 中 key 字段的值
     * @param array $splitOrderList
     * @return string
     */
    public static function getSplitOrderListWithKey(array $splitOrderList, string $key): string
    {
        return data_get(data_get($splitOrderList, '*.0', []), '0.' . $key, '');
    }


    /**
     * @desc RSA解密
     * @param string $ciphertext
     * @return string
     * @throws Exception
     */
    public static function decryption(string $ciphertext): string
    {
        $privateKey = file_get_contents(app_path('Services/Business/ThirdpartyLogicServices/Service/Temu/Secret/rsa_private_key.pem'));
        if (!$privateKey) {
            throw new Exception('Private key not found');
        }

        $keyResource = openssl_pkey_get_private($privateKey);
        if (!$keyResource) {
            throw new Exception('Invalid private key');
        }

        $decrypted = '';
        $result = openssl_private_decrypt(base64_decode($ciphertext), $decrypted, $keyResource, OPENSSL_PKCS1_PADDING);


        if (!$result) {
            throw new Exception('Decryption failed');
        }

        return $decrypted;
    }


    /**
     * @desc 参数排序
     * @param array $params
     * @return array
     */
    private static function sortParams(array $params): array
    {
        //
        //        foreach ($params as &$value) {
        //            if (is_array($value)) {
        //                $value = self::sortParams($value);
        //            }
        //        }
        ksort($params);

        return $params;
    }

    /**
     * @desc 构建签名源串
     * @param array $params
     * @param string $clientSecret
     * @return string
     */
    private static function buildSignSource(array $params, string $clientSecret): string
    {
        $signSrcBuilder = $clientSecret;

        foreach ($params as $key => $value) {
            if (is_array($value)) {
                $value = json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            } elseif (is_bool($value)) {
                $value = $value ? 'true' : 'false';
            } elseif (is_null($value)) {
                $value = 'null';
            }
            $signSrcBuilder .= $key . $value;
        }
        $signSrcBuilder .= $clientSecret;

        return $signSrcBuilder;
    }

    /**
     * @desc md5加密
     * @param string $str
     * @return string
     */
    private static function md5(string $str): string
    {
        return hash('md5', $str);
    }


    /**
     * base64图片旋转
     * @param string $base64Image base64图片
     * @param string $rotate 逆时针旋转角度
     * @return string
     */
    public static function rotatePngImage(string $base64Image, string $rotate): string
    {
        $rotate = -intval($rotate);
        // 去除base64头部
        if (str_contains($base64Image, ',')) {
            $base64Image = substr(strstr($base64Image, ','), 1);
        }
        // 替换空格
        $base64Image = str_replace(' ', '+', $base64Image);
        // 转换为图片
        $image = imagecreatefromstring(base64_decode($base64Image));
        ob_start();
        $rotatedImage = imagerotate($image, $rotate, 0);
        // 只支持png格式
        imagepng($rotatedImage);
        $imageData = ob_get_contents();
        ob_end_clean();
        return base64_encode($imageData);
    }


    /**
     * @desc 保存图片
     * @param string $base64
     */
    public static function saveImage(string $base64): void
    {
        $extension = Helper::getBase64Extension($base64);
        $base64Md5 = md5($base64 . microtime());
        $fileName = \Storage::disk('local')->path($base64Md5);
        file_put_contents("$fileName.$extension", base64_decode($base64));
    }


    /**
     * @desc 旋转pdf图片
     * @param string $base64Image
     * @param string $rotate
     * @return string
     * @throws \ImagickException
     */
    public static function rotatePdfImage(string $base64Image, string $rotate): string
    {
        $rotate = -intval($rotate);
        // 去除base64头部
        if (str_contains($base64Image, ',')) {
            $base64Image = substr(strstr($base64Image, ','), 1);
        }
        // 替换空格
        $base64Image = str_replace(' ', '+', $base64Image);
        $imageData = base64_decode($base64Image);
        $imagick = new \Imagick();
        // 设置固定分辨率 防止图片旋转后变模糊
        $imagick->setResolution(300, 300);
        $imagick->readImageBlob($imageData);
        // 不设置背景色
        $backgroundColor = new \ImagickPixel('none');
        $imagick->rotateImage($backgroundColor, $rotate);
        // 设置图片质量
        $imagick->setImageCompressionQuality(100);
        $rotatedImage = base64_encode($imagick->getImageBlob());
        $imagick->clear();
        $imagick->destroy();
        return $rotatedImage;
    }

    /**
     * @desc 获取旋转后的图片
     * @param string $imgType
     * @param string $imgRotateDegree
     * @param string $shippingLabel
     * @return string
     * @throws \ImagickException
     */
    public static function getRotateLabel(string $imgType, string $imgRotateDegree, string $shippingLabel): string
    {
        if ($imgRotateDegree == 0) {
            return $shippingLabel;
        }
        // 不区分大小写
        if (strtolower($imgType) === 'png') {
            $rotatedImage = self::rotatePngImage($shippingLabel, $imgRotateDegree);
        } else {
            // pdf,jpg 等图片都支持
            $rotatedImage = self::rotatePdfImage($shippingLabel, $imgRotateDegree);
        }
        return $rotatedImage;
    }
}
