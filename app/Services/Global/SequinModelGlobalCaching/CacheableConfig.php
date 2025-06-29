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

    public function loadCacheableConfig()
    {
        if (!$this->cacheableGlobalConfig) {
            $this->cacheableGlobalConfig = config('sequin_global_cache');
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
        }
    }

    public function getCacheableConfig(): array| null
    {
        return $this->cacheableGlobalConfig;
    }
}
