<?php

namespace App\Services\Global\SequinModelGlobalCaching;

trait CacheableConfig
{
    protected array|null $cacheableGlobalConfig = null;
    /**
     * 是否启用全局缓存
     * @var bool
     */
    protected bool $cacheableGlobalConfigEnabled = false;
    /**
     * 缓存驱动
     * @var string|null
     */
    protected string|null $cacheableGlobalConfigCacheDriver = null;
    /**
     * 缓存前缀
     * @var string|null
     */
    protected string|null $cacheableGlobalConfigCachePrefix = 'sequin';

    /**
     * 是否记录缓存查询日志，方便调试是否命中缓存
     * @var bool
     */
    protected bool $cacheableGlobalConfigCacheQueryLog = true;

    /**
     * 是否使用缓存查询结果
     * @var bool
     */
    protected bool $cacheableGlobalConfigUseCacheResult = false;

    /**
     * 是否对比缓存和数据库的数据，如id或更新时间不一致则告警通知
     * @var bool
     */
    protected bool $cacheableGlobalConfigCheckCacheValueCompare = true;

    public function loadCacheableConfig()
    {
        if (!$this->cacheableGlobalConfig) {
            $this->cacheableGlobalConfig = config('sequin_global_cache');
        }
        if (isset($this->cacheableGlobalConfig['enabled'])) {
            $this->cacheableGlobalConfigEnabled = $this->cacheableGlobalConfig['enabled'];
        }
        if (isset($this->cacheableGlobalConfig['cache_driver'])) {
            $this->cacheableGlobalConfigCacheDriver = $this->cacheableGlobalConfig['cache_driver'];
        }
        if (isset($this->cacheableGlobalConfig['cache_prefix'])) {
            $this->cacheableGlobalConfigCachePrefix = $this->cacheableGlobalConfig['cache_prefix'];
        }
        if (isset($this->cacheableGlobalConfig['cache_query_log'])) {
            $this->cacheableGlobalConfigCacheQueryLog = $this->cacheableGlobalConfig['cache_query_log'];
        }
        if (isset($this->cacheableGlobalConfig['use_cache_result'])) {
            $this->cacheableGlobalConfigUseCacheResult = $this->cacheableGlobalConfig['use_cache_result'];
        }
        if (isset($this->cacheableGlobalConfig['check_cache_value_compare'])) {
            $this->cacheableGlobalConfigCheckCacheValueCompare = $this->cacheableGlobalConfig['check_cache_value_compare'];
        }
    }

    public function getCacheableConfig(): array|null
    {
        return $this->cacheableGlobalConfig;
    }
}
