<?php

namespace App\Services\Global\Validation;

use App\Exceptions\LogicException;
use App\Helper;
use App\Services\Business\Inventory\CurrentWarehouse;

class WarehouseAcl
{
    use CurrentWarehouse;

    // 验证业务订单所属的 warehouse_id 是否与当前登录用户的 warehouse_id 一致
    public static function validateOrderWarehouseOwnership($orderWarehouseId)
    {
        // 获取 request 中的 warehouseId, 如果没有，就使用当前登录用户的 warehouse_id
        /** @psalm-suppress UndefinedMagicMethod */
        $currentWarehouseId = request()->inputValueEmptyDefault('warehouseId', self::currentWarehouse());
        if ($orderWarehouseId != $currentWarehouseId) {
            // 如果不一致，抛出异常
            throw new LogicException(Helper::trans('warehouse-acl.order-warehouse-mismatch'), 422);
        }
    }
}
