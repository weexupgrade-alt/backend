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
            OutboundOrder::PACKAGE_TYPE_CUSTOM => OutboundOrder::PACKAGE_TYPE_BUBBLE, // custom 按泡沫袋计算
            OutboundOrder::PACKAGE_TYPE_BUBBLE => OutboundOrder::PACKAGE_TYPE_BUBBLE,
            OutboundOrder::PACKAGE_TYPE_PLASTIC => OutboundOrder::PACKAGE_TYPE_PLASTIC,
            OutboundOrder::PACKAGE_TYPE_BOX => OutboundOrder::PACKAGE_TYPE_BOX,
        ],
        Warehouse::CURRENCY_CAD => [
            OutboundOrder::PACKAGE_TYPE_CUSTOM => OutboundOrder::PACKAGE_TYPE_BUBBLE,
            OutboundOrder::PACKAGE_TYPE_BUBBLE => OutboundOrder::PACKAGE_TYPE_BUBBLE,
            OutboundOrder::PACKAGE_TYPE_PLASTIC => OutboundOrder::PACKAGE_TYPE_PLASTIC,
            OutboundOrder::PACKAGE_TYPE_BOX => OutboundOrder::PACKAGE_TYPE_BOX,
        ],
    ]
];
