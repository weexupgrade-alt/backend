<?php

namespace App;

/**
 * App\BulkOutboundOrderBatch
 * 虚拟 model 方便设置大宗分拣出库查询属性
 *
 * @package App
 */
class BulkOutboundOrderBatch extends AppModel
{
    public static function getFilters()
    {
        return [
            self::warehouseFilter(),
            [
                'type' => 'text',
                'lable' => '客户ID',
                'placeholder' => '用户ID',
                'name' => 'queryUserId',
            ],
            [
                'type' => 'text',
                'lable' => 'SKU/条码',
                'placeholder' => 'SKU/条码',
                'name' => 'barCode',
            ],
            [
                'lable' => '订单号',
                'placeholder' => '订单号',
                'name' => 'queryOrderId',
                'type' => 'text',
                'validations' => [
                    'isAlphanumeric' => true
                ],
            ],
        ];
    }
}
