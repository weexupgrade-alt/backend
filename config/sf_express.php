<?php

return [
    'env'                  => env('APP_ENV', 'local'),
    'test'                 => [
        'sign_key'               => '123456',
        'access_code'            => 'TEST123456',
        'check_word'             => 'TEST123456',
        'user_id'                => 80000,
        'sys_code'               => 'TEST123',
        'environment_value_enum' => ['local', 'develop'],
        'sg'                     => [
            'dispatch' => 'https://dev-api.ziptosg.com/transfer?a=',
            'url'      => 'https://sfapi-sbox.sf-express.com' // 沙箱环境

        ]
    ],
    'prod'                 => [
        'sign_key'               => '123456',
        'access_code'            => 'PROD123456',
        'check_word'             => 'PROD123456',
        'user_id'                => 80000,
        'sys_code'               => 'PROD123',
        'environment_value_enum' => ['production'],
        'sg'                     => [
            'dispatch' => 'https://api.ziptosg.com/transfer?a=',
            'url'      => 'https://sfapi.sf-express.com' // 生产环境
        ]
    ],
    'common_service'       => [
        'sku-change-info-push'               => [                         // 3.12 商品回传接口
            'push_type' => 'sku-change-info-push',
            'service'   => 'UPLOAD_ITEM_SERVICE',
            'body'      => 'UploadOmsItemRequest',
            'uri'       => 'sku-change-info-push'
        ],
        'customer-label-order-status-change' => [
            'push_type' => 'customer-label-order-status-change',
            'service'   => 'UPLOAD_ORDER_STATUS_SERVICE',
            'body'      => 'UploadOrderStatusRequest',
            'uri'       => 'customer-label-order-status-change'
        ],
        'customer-label-order-detail-push'   => [
            'push_type' => 'customer-label-order-detail-push',
            'service'   => 'UPLOAD_SALE_ORDER_SERVICE',
            'body'      => 'UploadSaleOrderRequest',
            'uri'       => 'customer-label-order-detail-push'
        ],
        'sf-inventory-change-push'           => [
            'push_type' => 'sf-inventory-change-push',
            'service'   => 'UPLOAD_INVENTORY_TRANS_SERVICE',
            'body'      => 'UploadInventoryTransRequest',
            'uri'       => 'sf-inventory-change-push'
        ],
    ],
    'supported_warehouses' => [
        'TX1',
        'NC1',
        'IL1',
        'CA1'
    ],
];
