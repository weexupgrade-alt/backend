<?php

namespace App;

use App\Helper;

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
                'lable' => Helper::trans('bulk-outbound-order.get-filters.customer-id'),
                'placeholder' => Helper::trans('bulk-outbound-order.get-filters.user-id'),
                'name' => 'queryUserId',
            ],
            [
                'type' => 'text',
                'lable' => Helper::trans('bulk-outbound-order.get-filters.sku-barcode'),
                'placeholder' => Helper::trans('bulk-outbound-order.get-filters.sku-barcode'),
                'name' => 'barCode',
            ],
            [
                'lable' => Helper::trans('bulk-outbound-order.get-filters.order-id'),
                'placeholder' => Helper::trans('bulk-outbound-order.get-filters.order-id'),
                'name' => 'queryOrderId',
                'type' => 'text',
                'validations' => [
                    'isAlphanumeric' => true
                ],
            ],
        ];
    }
}
