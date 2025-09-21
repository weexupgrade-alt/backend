<?php

return [
    'env'                                 => env('APP_ENV', 'local'),
    'test'                                => [
        'sign_key'               => '123456',
        'access_code'            => 'TEST123456',
        'check_word'             => 'TEST123456',
        'user_id'                => 84471,
        'sys_code'               => 'TEST123',
        'environment_value_enum' => ['local', 'develop'],
        'sg'                     => [
            'dispatch' => 'https://dev-api.ziptosg.com/transfer?a=',
            'url'      => 'https://sfapi-sbox.sf-express.com' // 沙箱环境

        ]
    ],
    'prod'                                => [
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
    'common_service'                      => [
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
        'sf-inbound-order-detail-push'           => [
            'push_type' => 'sf-inbound-order-detail-push',
            'service'   => 'UPLOAD_PURCHASE_ORDER_SERVICE',
            'body'      => 'UploadPurchaseOrderRequest',
            'uri'       => 'sf-inbound-order-detail-push'
        ],
    ],
    'supported_warehouses'                => [
        'TX1',
        'NC1',
        'IL1',
        'CA1'
    ],
    'sf_supported_bulk_shipping_channels' => [                                                         // 大宗三方上传支持的物流产品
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
            'YANWEN Express Standard'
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
            'YANWEN Express Standard'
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
            'YANWEN Express Standard'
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
            'YANWEN Express Standard'
        ],
    ],
];
