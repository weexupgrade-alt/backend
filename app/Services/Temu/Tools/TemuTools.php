<?php

namespace App\Services\Temu\Tools;

use App\Warehouse;
use App\Exceptions\LogicException;

class TemuTools
{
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
        $data['client_id'] = config('temu.client_id');
        $data['target_client_id'] = config('temu.target_client_id');
        $data['timestamp'] = time();
        $data['data_type'] = 'JSON';
        $data['sign'] = self::makeSign($data);

        return $data;
    }

    /**
     * @desc 获取出库单订单号
     * @param string $input
     * @return string
     */
    public static function convertOrderNumber(string $input): string
    {
        // 使用正则表达式去除前缀
        return preg_replace('/^(订单号：|出库单单号：)/', '', $input);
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
            throw new LogicException('仓储代码不能为空');
        }
        $warehouse = Warehouse::where(['code' => $warehouseCode, 'active' => true])->first();
        if (!$warehouse) {
            throw new LogicException('未找到海外仓信息');
        }
        return $warehouse;
    }

    public static function signRequest(array $data): string
    {

        unset($data['sign']);           // 去除sign参数
        $secretKey = config('temu.app_secret');
        $sortedParams = self::sortParams($data);
        $signSource = self::buildSignSource($sortedParams, $secretKey);

        return strtoupper(self::md5($signSource));
    }

    private static function sortParams(array $params): array
    {

        foreach ($params as &$value) {
            if (is_array($value)) {
                $value = self::sortParams($value);
            }
        }
        ksort($params);

        return $params;
    }

    private static function buildSignSource(array $params, string $clientSecret): string
    {
        $signSrcBuilder = $clientSecret;

        foreach ($params as $key => $value) {
            if (is_array($value)) {
                $value = json_encode($value, JSON_UNESCAPED_UNICODE);
            }
            $signSrcBuilder .= $key . $value;
        }
        $signSrcBuilder .= $clientSecret;

        return $signSrcBuilder;
    }

    private static function md5(string $str): string
    {
        return hash('md5', $str);
    }
}
