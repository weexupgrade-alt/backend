<?php

namespace App;

/**
 * App\OutboundOrderBatch
 * 虚拟 model 方便设置产品拣货出库查询属性
 *
 * @package App
 */
class OutboundOrderBatch extends AppModel
{
    public static function getFilters()
    {
        return [
            self::warehouseFilter(),
            [
                'label' => 'orderId',
                'name' => 'queryOrderId',
                'type' => 'text',
                'validations' =>  [
                    'isAlphanumeric' => true
                ]
            ],
            [
                'label' => 'user_id',
                'name' => 'queryUserId',
                'type' => 'text',
            ],
            [
                'label' => 'i18n_t_SKU/条码',
                'name' => 'barCode',
                'type' => 'text',
            ],
            self::shippingChannelFilter('queryShippingChannel'),
            [
                'type' => 'select',
                'name' => 'queryIsMultiOrder',
                'label' => 'models.outbound-order.filter.is-multi-order',
                'options' => 'enums.bool',
            ],
            [
                'type' => 'select',
                'name' => 'queryHasPackage',
                'label' => 'has_package',
                'options' => 'enums.bool',
            ],
        ];
    }
}
