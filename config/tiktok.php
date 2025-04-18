<?php

return [
    'env'                              => env('APP_ENV', 'local'),
    'prod'                             => [
        'app_key'                          => '6f91mla9h3hnb',
        'app_secret'                       => '9d391fba8104268fb372530e429d05ffa397e12e',
        'dispatch'                         => 'https://api.ziptousa.com/transfer?a=',
        'b_app_key'                        => 'd0e5b517c183f4cae65c0fdcebd5ad55',
        'b_app_secret'                     => '710c57d85743ff191a931a4d50ac8700',
        'b_provider_id'                    => "7470772149211072274",
        'environment_value_enum'           => ['production'],
        'before_token_expire_time'         => 60 * 60 * 2,                              // 提前2小时刷新token
        'before_refresh_token_expire_time' => 60 * 60 * 24 * 7,                         // 提前7天告知用户重新授权
        'interval_time'                    => 1,
        'interval_time_unit'               => 'HOUR',
    ],
    'test'                             => [
        'app_key'                          => '6f91mla9h3hnb',
        'app_secret'                       => '9d391fba8104268fb372530e429d05ffa397e12e',
        'dispatch'                         => 'https://dev-api.ziptousa.com/transfer?a=',
        'b_app_key'                        => 'd0e5b517c183f4cae65c0fdcebd5ad55',
        'b_app_secret'                     => '710c57d85743ff191a931a4d50ac8700',
        'b_provider_id'                    => "7470772149211072274",
        'environment_value_enum'           => ['local', 'develop', 'grey'],
        'before_token_expire_time'         => 60 * 60 * 2,                              // 提前2小时刷新token
        'before_refresh_token_expire_time' => 60 * 60 * 24 * 7,                         // 提前7天告知用户重新授权
        'interval_time'                    => 1,
        'interval_time_unit'               => 'HOUR',
    ],
    'common_url'                       => [
        'search-products'                          => [
            'host'         => 'https://open-api.tiktokglobalshop.com',
            'uri'          => '/product/202502/products/search',
            'method'       => 'POST',
            'content_type' => 'application/json',
            'page_size'    => 100,
            'status'       => 'ACTIVATE',  //ALL, DRAFT, PENDING, FAILED, ACTIVATE, SELLER_DEACTIVATED, PLATFORM_DEACTIVATED, FREEZE, DELETED
        ],
        'get-warehouse-list'                       => [
            'host'         => 'https://open-api.tiktokglobalshop.com',
            'uri'          => '/logistics/202309/warehouses',
            'method'       => 'GET',
            'content_type' => 'application/from-data',
        ],
        'get-token'                                => [
            // ?app_key={appKey}&app_secret={ppSecret}&auth_code={shopCode}&grant_type=authorized_code
            'host'         => 'https://auth.tiktok-shops.com',
            'uri'          => '/api/v2/token/get',
            'method'       => 'GET',
            'content_type' => 'application/from-data',
        ],
        'get-shop'                                 => [
            'host'         => 'https://open-api.tiktokglobalshop.com',
            'uri'          => '/authorization/202309/shops',
            'method'       => 'GET',
            'content_type' => 'application/from-data',
        ],
        'refresh-token'                            => [
            // ?app_key={appKey}&app_secret={appSecret}&refresh_token={refreshToken}&grant_type=refresh_token
            'host'         => 'https://auth.tiktok-shops.com',
            'uri'          => '/api/v2/token/refresh',
            'method'       => 'GET',
            'content_type' => 'application/from-data',
        ],
        'get-order-list'                           => [
            'host'         => 'https://open-api.tiktokglobalshop.com',
            'uri'          => '/order/202309/orders/search',
            'method'       => 'POST',
            'content_type' => 'application/json',
            'page_size'    => 100
        ],
        'get-order-detail'                         => [
            'host'         => 'https://open-api.tiktokglobalshop.com',
            'uri'          => '/order/202309/orders',
            'method'       => 'GET',
            'content_type' => 'application/from-data',
        ],
        'get-package-shipping-document'            => [
            'host'          => 'https://open-api.tiktokglobalshop.com',
            'uri'           => '/fulfillment/202309/packages/{package_id}/shipping_documents',
            'method'        => 'GET',
            'content_type'  => 'application/from-data',
            'document_type' => 'SHIPPING_LABEL', // SHIPPING_LABEL, PACKING_SLIP, SHIPPING_LABEL_AND_PACKING_SLIP, SHIPPING_LABEL_PICTURE,HAZMAT_LABEL,INVOICE_LABEL
            'document_size' => 'A6', // A6, A5
        ],
        'mark-package-as-shipped'                  => [
            'host'         => 'https://open-api.tiktokglobalshop.com',
            'uri'          => '/fulfillment/202309/orders/{order_id}/packages',
            'method'       => 'POST',
            'content_type' => 'application/json',
        ],
        'package-fulfillment-information-feedback' => [
            'host'         => 'https://mzl-logistics.tiktokv-us.com',
            'uri'          => '/supply_chain/gwh/package_fulfillment_information_feedback',
            'method'       => 'POST',
            'content_type' => 'application/x-www-form-urlencoded',
        ],
        'request-cancel-order'                     => [
            'host'         => 'https://open-api.tiktokglobalshop.com',
            'uri'          => '/return_refund/202309/cancellations',
            'method'       => 'POST',
            'content_type' => 'application/json',
        ],
        'request-cancel-bulk-order'                => [
            'host'         => 'https://open-api.tiktokglobalshop.com',
            'uri'          => '/return_refund/202309/cancellations',
            'method'       => 'POST',
            'content_type' => 'application/json',
        ],
    ],
    'supported_shipping_channels'      => [                                                               // 小包仓库支持的物流产品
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
    'supported_bulk_shipping_channels' => [                                                                 // 大宗三方上传支持的物流产品
        'IL1' => [
            'TT Virtual UDP',
        ],
        'CA1' => [
            'TT Virtual UDP',
        ],
        'NC1' => [
            'TT Virtual UDP',
        ],
        'TX1' => [
            'TT Virtual UDP',
        ],
    ],
    'supported_warehouses'             => [
        'TX1',
        'NC1',
        'IL1',
        'CA1'
    ],
    'carrier_map'                      => [
        'ZIPTO_EXP'       => 'USPS',
        'ZIPTO_EXP_PLUS'  => 'USPS',
        'DHL_EC_EXP_PLUS' => 'USPS',
        'DHL_EC_MAX'      => 'USPS',
        'DHL_EC_EXP'      => 'USPS',
        'UPS_GRD'         => 'UPS',
        'FedEx_GRD_LARGE' => 'FedEx'
    ],
    // 已确认物流商id不会因为店铺变化而变化
    'shipping_provider_id_map'         => [
        'USPS'  => '7117858858072016686',
        'UPS'   => '7117859084333745966',
        'FedEx' => '7129720299146184490'
    ],
];
