<?php

namespace App;

/**
 * App\ScanOutboundOrder
 * 虚拟 model 方便设置大宗分拣出库查询属性
 *
 * @package App
 */
class ScanOutboundOrder extends AppModel
{
    public static function getFilters()
    {
        return [
            self::warehouseFilter(),
            [
                'type' => 'text',
                'name' => 'queryUserId',
                'label' => 'user_id',
            ],
            [
                'type' => 'text',
                'name' => 'queryOrderId',
                'label' => 'orderId',
                'validations' => [
                    'isAlphanumeric' => true
                ]
            ],
        ];
    }
}
