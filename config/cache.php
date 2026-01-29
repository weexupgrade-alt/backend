<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Default Cache Store
    |--------------------------------------------------------------------------
    |
    | This option controls the default cache connection that gets used while
    | using this caching library. This connection is used when another is
    | not explicitly specified when executing a given caching function.
    |
    | Supported: "apc", "array", "database", "file", "memcached", "redis"
    |
    */

    'default' => env('CACHE_DRIVER', 'file'),

    /*
    |--------------------------------------------------------------------------
    | Cache Stores
    |--------------------------------------------------------------------------
    |
    | Here you may define all of the cache "stores" for your application as
    | well as their drivers. You may even define multiple stores for the
    | same cache driver to group types of items stored in your caches.
    |
    */

    'stores' => [

        'apc' => [
            'driver' => 'apc',
        ],

        'array' => [
            'driver' => 'array',
        ],

        'database' => [
            'driver' => 'database',
            'table' => 'cache',
            'connection' => null,
        ],

        'file' => [
            'driver' => 'file',
            'path' => storage_path('framework/cache/data'),
        ],

        'memcached' => [
            'driver' => 'memcached',
            'persistent_id' => env('MEMCACHED_PERSISTENT_ID'),
            'sasl' => [
                env('MEMCACHED_USERNAME'),
                env('MEMCACHED_PASSWORD'),
            ],
            'options' => [
                // Memcached::OPT_CONNECT_TIMEOUT  => 2000,
            ],
            'servers' => [
                [
                    'host' => env('MEMCACHED_HOST', '127.0.0.1'),
                    'port' => env('MEMCACHED_PORT', 11211),
                    'weight' => 100,
                ],
            ],
        ],

        'redis' => [
            'driver' => 'redis',
            'connection' => 'default',
        ],

    ],

    /*
    |--------------------------------------------------------------------------
    | Cache Key Prefix
    |--------------------------------------------------------------------------
    |
    | When utilizing a RAM based store such as APC or Memcached, there might
    | be other applications utilizing the same cache. So, we'll specify a
    | value to get prefixed to all our keys so we can avoid collisions.
    |
    */

    'prefix' => 'laravel',

    // 订单价格表相关缓存
    'outbound_order_cache' => [
        'enabled' => env('OUTBOUND_ORDER_CACHE_ENABLED', true),
        'ttl' => env('OUTBOUND_ORDER_CACHE_TTL', 86400), // 一天
        'version' => env('CACHE_VERSION', 'v1'), // 版本号，修改此值可清空所有缓存
        'keys' => [
            // 出库单依赖关系
            'outbound_order_relateds' => 'backend_app:data_versions:outbound_order_relateds:{id}',
            // 基础数据版本号
            'base_version' => 'backend_app:data_versions:outbound_order_data_version_one_relateds:{id}',
            // 关联数据版本号
            'related_version' => 'backend_app:data_versions:outbound_order_data_version_more_relateds:{table}:{id}',
            // 全局数据版本号
            'global_version' => 'backend_app:data_versions:outbound_order_data_version_all_relateds',
            // price_table缓存
            'price_table_cache' => 'backend_app:outbound_orders_price_table:{aggregateVersion}',
        ]
    ],

];
