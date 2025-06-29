<?php

namespace App\Services\Global\SequinModelGlobalCaching;

use App\Services\Global\SequinModelGlobalCaching\CacheableBuilder;
use App\Services\Global\SequinModelGlobalCaching\FlushQueryCacheObserver;
use Illuminate\Database\Eloquent\Model;

trait SequinModelGlobalCacheable
{
    /**
     *
     * @var array | null
     */
    private array|null $globalCacheQueryLogs = [];

    private bool $isQueryGlobalCacheable = false;

    /**
     * Boot the trait.
     *
     * @return void
     */
    public static function bootSequinModelGlobalCacheable()
    {
        /** @var \Illuminate\Database\Eloquent\Model $this */
        static::observe(
            static::getFlushQueryCacheObserver()
        );
    }

    /**
     * Get the observer class name that will
     * observe the changes and will invalidate the cache
     * upon database change.
     *
     * @return string
     */
    protected static function getFlushQueryCacheObserver()
    {
        return FlushQueryCacheObserver::class;
    }

    /**
     * @return \Illuminate\Database\Eloquent\Builder
     */
    public function newEloquentBuilder($query)
    {
        $build = new CacheableBuilder($query);
        if ($this->globalCacheKeyColumns) {
            $build->setGlobalCacheKeyColumns($this->globalCacheKeyColumns);
        }
        return $build;
    }

    public function setIsQueryGlobalCacheable($isHaveCache = true): void
    {
        if (is_bool($isHaveCache)) {
            $this->isQueryGlobalCacheable = $isHaveCache;
        }
    }

    public function getIsQueryGlobalCacheable(): bool
    {
        return $this->isQueryGlobalCacheable;
    }

    public function setGlobalCacheQueryLog($log): void
    {
        $this->globalCacheQueryLogs[] = $log;
    }


    public function setNewGlobalCacheQueryLog($log): void
    {
        $this->globalCacheQueryLogs = $log;
    }

    public function getGlobalCacheQueryLog(): array|null
    {
        return $this->globalCacheQueryLogs;
    }
}
