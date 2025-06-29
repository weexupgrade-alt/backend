<?php

/**
 * 全局缓存中心配置
 */

return [
    /**
     * 是否启用全局缓存
     */
    'enabled' => env('SEQUIN_GLOBAL_CACHE_ENABLED', true),

    /**
     * 缓存驱动，为null默认使用CACHE_DRIVER的配置
     */
    'cache_driver' => env('SEQUIN_GLOBAL_CACHE_DRIVER', null),

    /**
     * 缓存前缀，现有格式：前缀:表名:字段:字段值 如：backend_app:commodities:id:123
     */
    'cache_prefix' => env('SEQUIN_GLOBAL_CACHE_PREFIX', 'backend_app'),

    /**
     * 是否记录缓存查询日志，方便调试是否命中缓存
     */
    'cache_query_log' => env('SEQUIN_GLOBAL_CACHE_QUERY_LOG', true),
];
