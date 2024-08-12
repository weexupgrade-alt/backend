<?php

namespace App\Services\Temu\Tools;

use App\Warehouse;
use App\Exceptions\LogicException;

class TemuTools
{
    // TODO: 待实现
    public static function checkSign(array $data): bool
    {
        return true;
    }

    // TODO: 待实现
    public static function makeSign(array $data): string
    {
        return 'test';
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
     * 获取对应仓库
     */
    public static function getWarehouse($warehouseCode)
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
}
