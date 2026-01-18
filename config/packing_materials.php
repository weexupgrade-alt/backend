<?php

use App\OutboundOrder;
use App\Warehouse;

// 创建一件代发订单时，如果客户选择了包材，重新判断可用渠道
// https://github.com/zipto/backend-app/issues/3556
return [
    'order_type' => [
        OutboundOrder::TYPE_OUTBOUND_ORDER
    ],
    'package_map' => [
        Warehouse::CURRENCY_USD => [
            OutboundOrder::PACKAGE_TYPE_CUSTOM => 'PAK_PAD', // M泡沫袋149
            OutboundOrder::PACKAGE_TYPE_BUBBLE => 'PAK_PAD', // M泡沫袋149
            OutboundOrder::PACKAGE_TYPE_PLASTIC => 'MAILER_SM', // S塑封袋149
            OutboundOrder::PACKAGE_TYPE_BOX => 'BOX_XS', // XS包装箱1266
        ],
        Warehouse::CURRENCY_CAD => [
            OutboundOrder::PACKAGE_TYPE_CUSTOM => 'PAK_PAD_CAD', // M泡沫袋
            OutboundOrder::PACKAGE_TYPE_BUBBLE => 'PAK_PAD_CAD', // M泡沫袋
            OutboundOrder::PACKAGE_TYPE_PLASTIC => 'PAK_MD_CAD', // M塑封袋
            OutboundOrder::PACKAGE_TYPE_BOX => 'BOX_XS_CAD', // XS包装箱
        ],
    ]
];
