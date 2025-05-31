<?php

namespace App\Services\Business\ThirdpartyLogicServices\Service\TikTok\Tools;

use App\Exceptions\LogicException;
use App\Helper;
use App\Models\Tiktok\ThirdPartyShopInfo;
use App\Services\Business\ThirdpartyLogicServices\Service\TikTok\Http\TikTokHttp;
use App\Services\Internal\Notify\Feishu;
use App\Warehouse;
use Imagick;
use ImagickException;
use ImagickPixel;

class TikTokTools
{
    use TikTokHttp;


    /**
     * @desc 生成请求ID
     * @return string
     */
    public static function makeUniqueRequestId(): string
    {
        return uniqid(date('YmdHis'));
    }


    /**
     * @desc 获取仓库信息
     *
     * @param  string  $warehouseCode
     *
     * @return Warehouse
     * @throws LogicException
     */
    public static function getWarehouse(string $warehouseCode): Warehouse
    {
        if (!$warehouseCode) {
            throw new LogicException(Helper::trans('tiktok-tools.get-warehouse.warehouse-code-empty'));
        }
        $warehouse = Warehouse::where(['code' => $warehouseCode, 'active' => true])->first();
        if (!$warehouse) {
            throw new LogicException(Helper::trans('tiktok-tools.get-warehouse.warehouse-not-found'));
        }

        return $warehouse;
    }


    /**
     * @desc 平台A计算签名
     *
     * @param  string  $uri
     * @param  string  $contentType
     * @param  array   $queryData
     * @param  array   $postData
     *
     * @return string
     */
    public static function makeSign(string $uri, string $contentType, array $queryData, array $postData = []): string
    {
        $appSecret = config('tiktok.env') !== 'production' ? config('tiktok.test.app_secret') : config('tiktok.prod.app_secret');
        unset($queryData['sign'], $queryData['access_token']);
        ksort($queryData);
        $str = $uri . implode('', array_map(fn ($key, $value) => $key . $value, array_keys($queryData), $queryData));
        if ($contentType === 'application/json') {
            $str .= json_encode($postData, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        }
        $str = $appSecret . $str . $appSecret;

        return hash_hmac('sha256', $str, $appSecret);
    }


    /**
     * @desc 平台B计算签名
     *
     * @param  array  $data
     *
     * @return string
     */
    public static function makeFeedbackSign(array $data): string
    {
        $appSecret = config('tiktok.env') !== 'production' ? config('tiktok.test.b_app_secret') : config('tiktok.prod.b_app_secret');
        // 排序数据
        ksort($data);
        // 拼接字符串
        $str = $appSecret;
        foreach ($data as $key => $value) {
            $str .= $key . $value;
        }
        $str .= $appSecret;

        // 计算MD5哈希值
        return md5($str);
    }


    /**
     * @desc 刷新&&保存tiktok店铺token
     *
     * @param  ThirdPartyShopInfo  $shopInfo
     *
     * @return array
     */
    public static function refreshToken(ThirdPartyShopInfo $shopInfo): array
    {
        $response = self::sendRequest('refresh-token', $shopInfo, [], [], [], Feishu::LEVEL_ERROR);
        if (!$response['success']) {
            // 刷新token失败
            return ['success' => false, 'msg' => Helper::trans('tiktok-tools.refresh-token.refresh-failed') . $response['msg']];
        }
        $authData = $response['data'];
        // 保存token
        $shopInfo->update([
            'shop_access_token'       => $authData['access_token'],
            'shop_refresh_token'      => $authData['refresh_token'],
            'access_token_expire_in'  => $authData['access_token_expire_in'],
            'refresh_token_expire_in' => $authData['refresh_token_expire_in'],
            'tk_open_id'              => $authData['open_id'],
            'tk_seller_name'          => $authData['seller_name'],
            'tk_seller_base_region'   => $authData['seller_base_region'],
            'tk_user_type'            => $authData['user_type'],
            'tk_granted_scopes'       => $authData['granted_scopes'],
        ]);

            return ['success' => true, 'msg' => Helper::trans('tiktok-tools.refresh-token.success')];
    }


    /**
     * 获取tk-label图片&&base64&转换&&大小处理
     *
     * @param  ThirdPartyShopInfo  $shopInfo
     * @param  string              $packageId
     *
     * @return string
     * @throws LogicException|ImagickException
     */
    public static function getLabelImageBase64(ThirdPartyShopInfo $shopInfo, string $packageId): string
    {
        $queryData = [
            'document_type' => config('tiktok.common_url.get-package-shipping-document.document_type'),
            'document_size' => config('tiktok.common_url.get-package-shipping-document.document_size'),
            'package_id'    => $packageId
        ];
        $append = [
            'package_id' => $packageId
        ];
        // 请求label图片
        $label = TikTokHttp::sendRequest('get-package-shipping-document', $shopInfo, $queryData, [], $append, Feishu::LEVEL_ERROR);
        if (!$label['success']) {
            throw new LogicException(Helper::trans('tiktok-tools.get-label-image-base64.get-label-failed') . $label['msg']);
        }
        $labelUrl = $label['data']['doc_url'];
        // 获取图片base64
        $pdfData = Helper::curl($labelUrl, false, false, true);
        if ($pdfData === false) {
            Feishu::sendNotifyText('tk_label_image_url 下载失败，原地址' . $labelUrl, Feishu::LEVEL_INFO, [Feishu::TAG_TIMEOUT]);
            throw new LogicException(Helper::trans('tiktok-tools.get-label-image-base64.download-failed') . $labelUrl);
        }
        $base64Data = base64_encode($pdfData);
        // 查看文件类型，
        $extension = Helper::getBase64Extension($base64Data);
        if (!in_array($extension, ['png', 'jpg', 'pdf'])) {
            throw new LogicException(Helper::trans('tiktok-tools.get-label-image-base64.unsupported-file-type') . $extension);
        }

        return self::resizeAndRotatePdfImage($base64Data, 0, 1200, 1800);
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
        return in_array($warehouseCode, config('tiktok.supported_warehouses'));
    }


    /**
     * @desc 检查物流渠道是否支持
     *
     * @param  string  $warehouseCode
     * @param  string  $logistic
     *
     * @return bool
     */
    public static function checkSupportLogisticsProduct(string $warehouseCode, string $logistic): bool
    {
        $config = config('tiktok.supported_shipping_channels');

        return isset($config[$warehouseCode]) && in_array($logistic, $config[$warehouseCode]);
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
        $config = config('tiktok.supported_bulk_shipping_channels');
        $lowercaseArray = array_map('strtolower', $config[$warehouseCode] ?? []);
        return isset($config[$warehouseCode]) && in_array(strtolower($logistic), $lowercaseArray);
    }


    /**
     * 获取费用名称映射
     *
     * @param  String  $key  key,name,chinese_name
     * @param  String  $val  key,name,chinese_name
     *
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
     * @desc 处理tk-label图片旋转&&缩放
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
     * @desc 保存图片
     *
     * @param  string  $base64
     */
    public static function saveImage(string $base64): void
    {
        $extension = Helper::getBase64Extension($base64);
        $base64Md5 = md5($base64 . microtime());
        /** @psalm-suppress UndefinedClass */
        $fileName = \Storage::disk('local')->path($base64Md5);
        file_put_contents("$fileName.$extension", base64_decode($base64));
    }


    /**
     * 计算当前脚本执行整点时间
     *
     * @return int
     */
    public static function getWholeHourTime(): int
    {
        $now = time();

        return $now - $now % 3600;
    }
}
