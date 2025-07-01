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

    /**
     * 是否对比缓存和数据库的数据，如id或更新时间不一致则告警通知。配置为 true 则会同时查询缓存和数据库数据出来对比
     */
    'check_cache_value_compare' => env('SEQUIN_GLOBAL_CACHE_CHECK_VALUE_COMPARE', true),

    /**
     * 是否使用缓存查询结果
     */
    'use_cache_result' => env('SEQUIN_GLOBAL_CACHE_USE_RESULT', false)
];
