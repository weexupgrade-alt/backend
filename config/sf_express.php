<?php

return [
    'env'                                 => env('APP_ENV', 'local'),
    'test'                                => [
        'sign_key'               => '123456',
        'access_code'            => 'TEST123456',
        'check_word'             => 'TEST123456',
        'user_id'                => 81229,
        'sys_code'               => 'ZMT',
        'environment_value_enum' => ['local', 'develop', 'grey'],
        'sg'                     => [
            'dispatch' => 'https://dev-api.ziptousa.com/transfer?a=',
            'url'      => 'https://sc-oms-outer-os.sit.sf-express.com'      // 测试环境
        ]
    ],
    'prod'                                => [
        'sign_key'               => '123456',
        'access_code'            => 'PROD123456',
        'check_word'             => 'PROD123456',
        'user_id'                => 84571,
        'sys_code'               => 'ZMT',
        'environment_value_enum' => ['production'],
        'sg'                     => [
            'dispatch' => 'https://sg-api.ziptousa.com/transfer?a=',
            'url'      => 'https://sc-oms-outer-os.sf-express.com' // 生产环境
        ]
    ],
    'common_service'                      => [
        'sku-change-info-push'               => [                       // 3.11 商品回传接口
            'push_type' => 'sku-change-info-push',
            'service'   => 'UPLOAD_ITEM_SERVICE',
            'body'      => 'UploadOmsItemRequest',
            'uri'       => 'omsdata/sku/nwmsomsdataupload'
        ],
        'customer-label-order-status-change' => [                       // 3.15 出库单状态回传接口
            'push_type' => 'customer-label-order-status-change',
            'service'   => 'UPLOAD_ORDER_STATUS_SERVICE',
            'body'      => 'UploadOrderStatusRequest',
            'uri'       => 'outbound/nwms/nwmscallbackapi'
        ],
        'transfer-order-status-change'       => [                       // 3.15 出库单状态回传接口
            'push_type' => 'transfer-order-status-change',
            'service'   => 'UPLOAD_ORDER_STATUS_SERVICE',
            'body'      => 'UploadOrderStatusRequest',
            'uri'       => 'outbound/nwms/nwmscallbackapi'
        ],
        'customer-label-order-detail-push'   => [                       // 3.14 出库明细回传接口
            'push_type' => 'customer-label-order-detail-push',
            'service'   => 'UPLOAD_SALE_ORDER_SERVICE',
            'body'      => 'UploadSaleOrderRequest',
            'uri'       => 'outbound/nwms/nwmscallbackapi'
        ],
        'transfer-order-detail-push'         => [                       // 3.14 出库明细回传接口
            'push_type' => 'transfer-order-detail-push',
            'service'   => 'UPLOAD_SALE_ORDER_SERVICE',
            'body'      => 'UploadSaleOrderRequest',
            'uri'       => 'outbound/nwms/nwmscallbackapi'
        ],
        'sf-inventory-change-push'           => [                       // 3.18 库存调整回传接口
            'push_type' => 'sf-inventory-change-push',
            'service'   => 'UPLOAD_INVENTORY_TRANS_SERVICE',
            'body'      => 'UploadInventoryTransRequest',
            'uri'       => 'inv/nwms/nwmsapiv2'
        ],
        'sf-inbound-order-detail-push'       => [                       // 3.13 入库明细回传接口
            'push_type' => 'sf-inbound-order-detail-push',
            'service'   => 'UPLOAD_PURCHASE_ORDER_SERVICE',
            'body'      => 'UploadPurchaseOrderRequest',
            'uri'       => 'inboundjavaprocess/nwms/nwmsinboundupload'
        ],
        'inbound-order-status-change'        => [                       // 3.22 - 3.25 入库单状态回传接口
            'push_type' => 'inbound-status-change',
            'service'   => 'UPLOAD_PURCHASE_ORDER_STATUS_SERVICE',
            'body'      => 'UploadPurchaseOrderStatusRequest',
            'uri'       => 'inboundjavaprocess/nwms/statuscallbackapi'
        ],
        'customer-label-order-delete-status' => [                       // 3.33 出库单删除回传接口
            'push_type' => '',
            'service'   => 'STANDARD_TRANSPARENT_TRANSMISSION',
            'body'      => '',
            'uri'       => 'java-outbound-core/zmtwms/accept'
        ],
    ],
    'supported_warehouses'                => [
        'IL1',                          // 目前顺丰只支持这个仓库
        // 'CA1'
    ],
    // 承运商名称        承运商编码        承运商产品编码
    // A3              BTG              US_USPS_GA
    // SFOWH           SFOWH            Destroy                     顺丰销毁库存订单 - 目前不支持
    // TEMU平台派送     TEMU             TEMU_GOFO
    // TEMU平台派送     TEMU             TEMU_UniUni
    // TEMU平台派送     TEMU             TEMU_USPS
    // TIKTOK平台派送   TIKTOK           TIKTOK_USPS_GA_US
    // UPSMG           TTUPSMI          US_UPS_MI_TT
    // US-Uni Uni      US_UNIUNI_EX     US_UNIUNI_EX
    // US-UPS          US_UPS GROUND_EX US_UPS GROUND_EX
    // 自提             SELFPICK         SELF_PICKUP_EXPRESS          顺丰自提 - 目前不支持
    'sf_supported_bulk_shipping_channels' => [                                                         // 大宗三方上传支持的物流产品
        'IL1' => [
            'US_USPS_GA',
            'TEMU_GOFO',
            'TEMU_UniUni',
            'TEMU_USPS',
            'TIKTOK_USPS_GA_US',
            'US_UPS_MI_TT',
            'US_UNIUNI_EX',
            'US_UPS GROUND_EX',
        ],
        // 'CA1' => [
        //     'US_USPS_GA',
        //     'TEMU_GOFO',
        //     'TEMU_UniUni',
        //     'TEMU_USPS',
        //     'TIKTOK_USPS_GA_US',
        //     'US_UPS_MI_TT',
        //     'US_UNIUNI_EX',
        //     'US_UPS GROUND_EX',
        // ]
    ],
    'transfer_company_code'               => [                       // 特殊处理转运客户编码
        'A3069'
    ],
];
