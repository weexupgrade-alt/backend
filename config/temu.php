<?php

return [
    'env' => env('APP_ENV', 'local'),
    'max_weight' => 20000,
    'time_out_retry_times' => 3,                                                           // 重试次数
    'test' => [
        'us' => [
            'dispatch' => 'https://dev-api.ziptousa.com/transfer?a=',
            'url' => 'https://openapi-b-global.temudemo.com/ark/router',
        ],
        'eu' => [
            'url' => 'https://openapi-b-eu.temudemo.com/ark/router',
        ],
        'client_id' => 'demo-825e59fdb66afae048ec37db4d6',                                  // 对应 temu 的 app_key
        'target_client_id' => 'b6817d656d6cd7777cacc44fa4990625',                           // 对应 temu 的 app_key
        'app_secret' => 'e3548ba6ed9b6a37848cf1c1975e21add85aa924',                         // 加签密钥
        'cache_expire' => 600,                                                              // 缓存时间(针对于商品信息)
        'environment_value_enum' => ['local', 'develop']
    ],
    'prod' => [
        'us' => [
            'dispatch' => 'https://api.ziptousa.com/transfer?a=',
            'url' => 'https://openapi-b-global.temu.com/ark/router',
        ],
        'eu' => [
            'url' => 'https://openapi-b-eu.temu.com/ark/router',
        ],
        'client_id' => '87d5b23b02c5bc5c29d8b25403eddbe3',
        'target_client_id' => 'bd4ccf66c61b69806e0ebe1e544d7e58',
        'app_secret' => '0ab782db77040efb80a78804905e68d6dfebe712',
        'cache_expire' => 600,
        'environment_value_enum' => ['production']
    ],
    'auth_key' => 'inGcWPz3cYl4EAOiCeDUy',
    'cw_provider_code' => 'ZIPTO',
    // @codingStandardsIgnoreStart
    'cw_provider_name' => '至美通',
    // @codingStandardsIgnoreStart
    'common_uri' => [
        'sku-change-info-push'                => 'bg.certified.warehouse.sku.info.change.push',       // 2.2 商品信息变更推送接口
        'warehouse-stock-apply-change-status' => 'bg.warehouse.stock.apply.change.status',            // 11.2 备货入库委托单状态回传接口
        'warehouse-stock-apply-received'      => 'bg.certified.warehouse.stock.apply.received',       // 11.3 备货入库委托单收货数量回传接口
        'warehouse-inventory-change-push'     => 'bg.certified.warehouse.inventory.change.push',      // 3.3 对接仓推送库存变动流水接口
        'delivery-fee-calc-push'              => 'bg.certified.warehouse.delivery.fee.calc.push',     // 6.2 预估派送费用推送接口
        'order-shipping-info-push'            => 'bg.certified.warehouse.order.shippingInfo.push',    // 4.3 合作仓推送订单发运信息
        'order-status-change'                 => 'bg.certified.warehouse.order.status.change',        // 4.4 合作仓订单状态变更接口
        'outbound-order-info-push'            => 'bg.certified.warehouse.outbound.order.info.push',   // 4.7 出库单信息推送接口
        'token-info-push'                     => 'bg.certified.warehouse.token.info.push',            // 1.1 授权信息推送接口
        'cooperation-change-push'             => 'bg.certified.warehouse.cooperation.change',         // 10.1 合作意向推送接口
        'scan-form-apply'                     => 'temu.certified.warehouse.waybill.scan.form.apply',  // 4.8 申请创建平台面单ScanForm文件
        'scan-form-query'                     => 'temu.certified.warehouse.waybill.scan.form.query',  // 4.9 查询已申请的平台面单ScanForm文件
    ],
    'supported_shipping_channels' => [                                                               // 小包仓库支持的物流产品
        'IL1' => [
            'FedEx_GRD_LARGE',
            'UPS_GRD',
            'DHL_EC_MAX',
            'DHL_EC_EXP',
            'ZIPTO_EXP',
            'ZIPTO_EXP_PLUS',
            'DHL_EC_EXP_PLUS',
        ],
        'CA1' => [
            'FedEx_GRD_LARGE',
            'UPS_GRD'
        ],
        'NC1' => [
            'FedEx_GRD_LARGE',
            'UPS_GRD'
        ],
        'TX1' => [
            'FedEx_GRD_LARGE',
            'UPS_GRD'
        ],
    ],
    'supported_bulk_shipping_channels' => [                                                         // 大宗三方上传支持的物流产品
        'IL1' => [
            'UPS Ground',
            'UPS Next Day Air Early',
            'UPS Next Day Air',
            'UPS 2nd Day Air',
            'UPS 3 Day Select',
            'UPS Surepost',
            'UPS Next Day Saver',
            'FedEx',
            'FedEx Ground',
            'FedEx Ground Economy',
            'USPS Ground Advantage',
            'UPS Next Day Air Saver',
            'UPS Ground saver',
            'GOFO EXPRESS Standard',
            'GOFO Ground',
            'GOFO Standard',
            'UniUni Standard',
            'YANWEN Express Standard',
            'SwiftX Standard',
            'USPS Ground Advantage Available via Logistics Provider',
            'Speedx Standard',
        ],
        'CA1' => [
            'UPS Ground',
            'UPS Next Day Air Early',
            'UPS Next Day Air',
            'UPS 2nd Day Air',
            'UPS 3 Day Select',
            'UPS Surepost',
            'UPS Next Day Saver',
            'FedEx',
            'FedEx Ground',
            'FedEx Ground Economy',
            'USPS Ground Advantage',
            'UPS Next Day Air Saver',
            'UPS Ground saver',
            'GOFO EXPRESS Standard',
            'GOFO Ground',
            'GOFO Standard',
            'UniUni Standard',
            'YANWEN Express Standard',
            'OnTrac Ground',
            'SwiftX Standard',
            'USPS Ground Advantage Available via Logistics Provider',
            'Speedx Standard',
        ],
        'NC1' => [
            'UPS Ground',
            'UPS Next Day Air Early',
            'UPS Next Day Air',
            'UPS 2nd Day Air',
            'UPS 3 Day Select',
            'UPS Surepost',
            'UPS Next Day Saver',
            'FedEx',
            'FedEx Ground',
            'FedEx Ground Economy',
            'USPS Ground Advantage',
            'UPS Next Day Air Saver',
            'UPS Ground saver',
            'GOFO EXPRESS Standard',
            'GOFO Ground',
            'GOFO Standard',
            'UniUni Standard',
            'YANWEN Express Standard',
            'SwiftX Standard',
            'USPS Ground Advantage Available via Logistics Provider',
            'Speedx Standard',
        ],
        'TX1' => [
            'UPS Ground',
            'UPS Next Day Air Early',
            'UPS Next Day Air',
            'UPS 2nd Day Air',
            'UPS 3 Day Select',
            'UPS Surepost',
            'UPS Next Day Saver',
            'FedEx',
            'FedEx Ground',
            'FedEx Ground Economy',
            'USPS Ground Advantage',
            'UPS Next Day Air Saver',
            'UPS Ground saver',
            'GOFO EXPRESS Standard',
            'GOFO Ground',
            'GOFO Standard',
            'UniUni Standard',
            'YANWEN Express Standard',
            'SwiftX Standard',
            'USPS Ground Advantage Available via Logistics Provider',
            'Speedx Standard',
        ],
    ],
    'supported_warehouses' => [
        'TX1',
        'NC1',
        'IL1',
        'CA1'
    ],
    'carrier_map' => [
        'ZIPTO_EXP' => 'USPS',
        'ZIPTO_EXP_PLUS' => 'USPS',
        'DHL_EC_EXP_PLUS' => 'USPS',
        'DHL_EC_MAX' => 'USPS',
        'DHL_EC_EXP' => 'USPS',
        'UPS_GRD' => 'UPS',
        'FedEx_GRD_LARGE' => 'FedEx'
    ]
];
