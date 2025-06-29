<?php

namespace App\Services\Global\SequinModelGlobalCaching;

use App\Helper;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Arr;

/**
 * @psalm-suppress MissingTemplateParam
 */
class CacheableBuilder extends Builder
{
    use ParseQueryBuilder;
    use CheckCacheValueCompare;
    use CacheableConfig;

    /**
     * Set if the caching should be avoided.
     *
     * @var bool
     */
    protected $avoidCache = false;

    protected array|null $globalCacheKeyColumns = null;

    public function __construct(QueryBuilder $query)
    {
        $this->loadCacheableConfig();
        $this->avoidCache = false;
        parent::__construct($query);
    }

    public function setGlobalCacheKeyColumns(array $columns): void
    {
        $this->globalCacheKeyColumns = $columns;
    }

    public function getFirstCacheWhereColumn(): array
    {
        $table = $this->model->getTable();
        $id = $this->model->getKeyName();
        //有 2 种格式 ，1. id  2. table.id
        $ret = [$id, $table . '.' . $id];
        if ($this->globalCacheKeyColumns) {
            foreach ($this->globalCacheKeyColumns as $column) {
                $ret[] = $column;
                $ret[] = $table . '.' . $column;
            }
        }
        return $ret;
    }

    /**
     * Indicate that the query should not be cached.
     *
     * @param bool $avoidCache
     */
    public function dontGlobalCache(bool $avoidCache = true): static
    {
        $this->avoidCache = $avoidCache;
        return $this;
    }

    /**
     * Alias for dontCache().
     *
     * @param bool $avoidCache
     */
    public function doNotGlobalCache(bool $avoidCache = true): static
    {
        return $this->dontGlobalCache($avoidCache);
    }

    private function useGlobalCache(): bool
    {
        if (!$this->cacheableGlobalConfigEnabled) {
            return false;
        }
        if ($this->avoidCache) {
            return false;
        }
        return true;
    }


    /**
     * @psalm-suppress InvalidReturnType
     */
    public function find($id, $columns = ['*'])
    {
        if (!$this->useGlobalCache()) {
            return parent::find($id, $columns);
        }
        try {
            $cacheResult = $this->findGlobalCache($id, $columns);
            $dbResult = parent::find($id, $columns);
            if (is_null($dbResult)) {
                return $dbResult;
            }
            //对比结果一致性
            if ($cacheResult) {
                // @phpstan-ignore-next-line
                $dbResult->setNewGlobalCacheQueryLog($cacheResult->getGlobalCacheQueryLog());
                // @phpstan-ignore-next-line
                $dbResult->setIsQueryGlobalCacheable($cacheResult->getIsQueryGlobalCacheable());
                $this->compareOneCacheValue($cacheResult->toArray(), $dbResult->toArray());
            } else {
                // @phpstan-ignore-next-line
                $dbResult->setNewGlobalCacheQueryLog([]);
                // @phpstan-ignore-next-line
                $dbResult->setIsQueryGlobalCacheable(false);
            }
        } catch (\Throwable $e) {
            $message = "Error in find cacheable builder message:" . $e->getMessage() . ',trace:' . $e->getTraceAsString();
            Helper::writeLog('sequin_model_global_cache', $message, "error", -1);
            return parent::find($id, $columns);
        }
        return $dbResult;
    }


    public function findMany($ids, $columns = ['*'])
    {
        if (!$this->useGlobalCache()) {
            return parent::findMany($ids, $columns);
        }
        try {
            $cacheResults = $this->findManyGlobalCache($ids, $columns);
            $dbResults = parent::findMany($ids, $columns);
            if (!$cacheResults->isEmpty()) {
                $cacheResultsGroupIds = $cacheResults->keyBy($this->model->getKeyName());
                $dbResults->map(function ($item, $key) use ($cacheResultsGroupIds) {
                    $keyVal = $item->getKey();
                    // @phpstan-ignore-next-line
                    $item->setNewGlobalCacheQueryLog($cacheResultsGroupIds[$keyVal]?->getGlobalCacheQueryLog());
                    // @phpstan-ignore-next-line
                    $item->setIsQueryGlobalCacheable($cacheResultsGroupIds[$keyVal]?->getIsQueryGlobalCacheable());
                    return $item;
                });
                $this->compareMoreCacheValue($cacheResults->toArray(), $dbResults->toArray());
            }
        } catch (\Throwable $e) {
            $message = "Error in findMany cacheable builder message:" . $e->getMessage() . ',trace:' . $e->getTraceAsString();
            Helper::writeLog('sequin_model_global_cache', $message, "error", -1);
            return parent::findMany($ids, $columns);
        }
        return $dbResults;
    }

    public function first($columns = ['*'])
    {
        if (!$this->useGlobalCache()) {
            return parent::first($columns);
        }
        try {
            $cacheResult = $this->firstGlobalCache($columns);
            $dbResult = parent::first($columns);
            if (is_null($dbResult)) {
                return $dbResult;
            }
            if ($cacheResult) {
                // @phpstan-ignore-next-line
                $dbResult->setNewGlobalCacheQueryLog($cacheResult->getGlobalCacheQueryLog());
                // @phpstan-ignore-next-line
                $dbResult->setIsQueryGlobalCacheable($cacheResult->getIsQueryGlobalCacheable());
                $this->compareOneCacheValue($cacheResult->toArray(), $dbResult->toArray());
            } else {
                // @phpstan-ignore-next-line
                $dbResult->setNewGlobalCacheQueryLog([]);
                // @phpstan-ignore-next-line
                $dbResult->setIsQueryGlobalCacheable(false);
            }
        } catch (\Throwable $e) {
            $message = "Error in first cacheable builder message:" . $e->getMessage() . ',trace:' . $e->getTraceAsString();
            Helper::writeLog('sequin_model_global_cache', $message, "error", -1);
            return parent::first($columns);
        }
        return $dbResult;
    }


    public function get($columns = ['*'])
    {
        if (!$this->useGlobalCache()) {
            return parent::get($columns);
        }
        try {
            $cacheResults = $this->getGlobalCache($columns);
            $dbResults = parent::get($columns);
            if (!$cacheResults->isEmpty()) {
                $cacheResultsGroupIds = $cacheResults->keyBy($this->model->getKeyName());
                $dbResults->map(function ($item, $key) use ($cacheResultsGroupIds) {
                    $keyVal = $item->getKey();
                    // @phpstan-ignore-next-line
                    $item->setNewGlobalCacheQueryLog($cacheResultsGroupIds[$keyVal]?->getGlobalCacheQueryLog());
                    // @phpstan-ignore-next-line
                    $item->setIsQueryGlobalCacheable($cacheResultsGroupIds[$keyVal]?->getIsQueryGlobalCacheable());
                    return $item;
                });
                $this->compareMoreCacheValue($cacheResults->toArray(), $dbResults->toArray());
            }
        } catch (\Throwable $e) {
            $message = "Error in get cacheable builder message:" . $e->getMessage() . ',trace:' . $e->getTraceAsString();
            Helper::writeLog('sequin_model_global_cache', $message, "error", -1);
            return parent::get($columns);
        }
        return $dbResults;
    }

    /**
     * Find a model by its primary key.
     *
     * @param mixed $id
     * @param array $columns
     * @return \Illuminate\Database\Eloquent\Model|\Illuminate\Database\Eloquent\Collection|static[]|static|null
     */
    public function findGlobalCache($id, $columns = ['*'])
    {
        if (!$this->isFindNoMoreWhereAndUseCache()) {
            return null;
        }
        $table = $this->model->getTable();
        $cache = $this->getGlobalCacheDriver();
        $cacheKey = $this->getModelCacheKey($table, $id);
        // 尝试从 Redis 获取缓存
        $cachedData = $cache->get($cacheKey);
        if ($cachedData) {
            // 如果缓存存在，解码并返回模型实例
            $data = json_decode($cachedData, true);
            if (isset($data['record'])) {
                // 如果指定了 $columns，过滤字段
                if ($columns !== ['*']) {
                    $data['record'] = Arr::only($data['record'], $columns);
                }
                $model = $this->model->newInstance();
                $model->setRawAttributes($data['record']);
                $model->exists = true;
                if ($this->cacheableGlobalConfigCacheQueryLog) {
                    // @phpstan-ignore-next-line
                    $model->setGlobalCacheQueryLog([$cacheKey => $data]);
                }
                // @phpstan-ignore-next-line
                $model->setIsQueryGlobalCacheable();
                //同时检查是否有软删除判断
                return $this->softDeleteStatusToModel($model);
            }
        }
        return null;
    }

    /**
     * Find multiple models by their primary keys.
     *
     * @param \Illuminate\Contracts\Support\Arrayable|array $ids
     * @param array $columns
     * @return \Illuminate\Support\Collection|null
     */
    public function findManyGlobalCache($ids, $columns = ['*'])
    {
        if (!$this->isFindNoMoreWhereAndUseCache()) {
            return null;
        }
        $results = $this->getModel()->newCollection([]);
        $cache = $this->getGlobalCacheDriver();
        $table = $this->model->getTable();
        $cacheKeys = [];
        foreach ($ids as $id) {
            $cacheKeys[] = $this->getModelCacheKey($table, $id);
        }
        //只有缓存里全部命中，才返回缓存里的数据
        $cacheMGetsValues = $cache->mget($cacheKeys);
        foreach ($cacheMGetsValues as $mGetKey => $cacheVal) {
            if (!$cacheVal) {
                return null;
            }
            $data = json_decode($cacheVal, true);
            if (isset($data['record'])) {
                // 如果指定了 $columns，过滤字段
                if ($columns !== ['*']) {
                    $data['record'] = Arr::only($data['record'], $columns);
                }
                $model = $this->model->newInstance();
                $model->setRawAttributes($data['record']);
                $model->exists = true;
                if ($this->cacheableGlobalConfigCacheQueryLog) {
                    // @phpstan-ignore-next-line
                    $model->setGlobalCacheQueryLog([$cacheKeys[$mGetKey] => $data]);
                }
                // @phpstan-ignore-next-line
                $model->setIsQueryGlobalCacheable();
                $results->push($this->softDeleteStatusToModel($model));
            }
        }
        return $results;
    }


    /**
     * Execute the query and get the first result.
     *
     * @param array|string $columns
     * @return \Illuminate\Database\Eloquent\Model|object|static|null
     */
    public function firstGlobalCache($columns = ['*'])
    {
        if (!$this->isFirstNoMoreWhereAndUseCache()) {
            return null;
        }
        $wheres = $this->getQuery()->wheres;
        $where = $wheres[0] ?? [];
        $firstCacheWhereColumn = $this->getFirstCacheWhereColumn();
        if (isset($where['column']) && in_array($where['column'], $firstCacheWhereColumn)) {
            $whereColumn = $where['column'];
            $whereType = $where['type'] ?? '';
            $whereOperator = $where['operator'] ?? '';
            $whereBoolean = $where['boolean'] ?? '';
            $whereValue = $where['value'] ?? '';
            //当且通过 where('指定缓存字段','值') 来查询时，尝试从缓存中获取数据
            if ($whereType == 'Basic' && $whereOperator == '=' && $whereBoolean == 'and') {
                $cache = $this->getGlobalCacheDriver();
                $table = $this->model->getTable();
                $cacheKey = $this->getModelCacheKey($table, $whereValue, $whereColumn);
                $cachedData = $cache->get($cacheKey);
                if ($cachedData) {
                    $data = json_decode($cachedData, true);
                    if (isset($data['record'])) {
                        // 如果指定了 $columns，过滤字段
                        if ($columns !== ['*']) {
                            $data['record'] = Arr::only($data['record'], $columns);
                        }
                        $model = $this->model->newInstance();
                        $model->setRawAttributes($data['record']);
                        $model->exists = true;
                        if ($this->cacheableGlobalConfigCacheQueryLog) {
                            // @phpstan-ignore-next-line
                            $model->setGlobalCacheQueryLog([$cacheKey => $data]);
                        }
                        // @phpstan-ignore-next-line
                        $model->setIsQueryGlobalCacheable();
                        //检查是否已被软删除
                        return $this->softDeleteStatusToModel($model);
                    }
                }
            }
        }
        return null;
    }

    public function getGlobalCache($columns = ['*'])
    {
        $whereValues = $this->isGetNoMoreWhereAndUseCache();
        if (!$whereValues) {
            return null;
        }
        $query = $this->getQuery();
        $wheres = $query->wheres;
        $where = $wheres[0];
        $cache = $this->getGlobalCacheDriver();
        $table = $this->model->getTable();
        $column = $where['column'];
        $cacheKeys = [];
        foreach ($whereValues as $whereValue) {
            $cacheKeys[] = $this->getModelCacheKey($table, $whereValue, $column);
        }
        $result = $this->getModel()->newCollection([]);
        //只有缓存里全部命中，才返回缓存里的数据
        $cacheMGetsValues = $cache->mget($cacheKeys);
        foreach ($cacheMGetsValues as $mGetKey => $mGetVal) {
            if (!$mGetVal) {
                return null;
            }
            $data = json_decode($mGetVal, true);
            if (isset($data['record'])) {
                // 如果指定了 $columns，过滤字段
                if ($columns !== ['*']) {
                    $data['record'] = Arr::only($data['record'], $columns);
                }
                $model = $this->model->newInstance();
                $model->setRawAttributes($data['record']);
                $model->exists = true;
                if ($this->cacheableGlobalConfigCacheQueryLog) {
                    // @phpstan-ignore-next-line
                    $model->setGlobalCacheQueryLog([$cacheKeys[$mGetKey] => $data]);
                }
                // @phpstan-ignore-next-line
                $model->setIsQueryGlobalCacheable();
                //检查是否已被软删除
                $result->push($this->softDeleteStatusToModel($model));
            }
        }
        return $result;
    }

    /**
     * Get the cache driver.
     *
     */
    public function getCacheDriver()
    {
        $driver = $this->cacheableGlobalConfigCacheDriver;
        return app('cache')->driver($driver);
    }

    /**
     * Get the cache object with tags assigned, if applicable.
     * @return \Predis\Client
     * @throws \Exception
     */
    public function getGlobalCacheDriver(): \Predis\Client
    {
        try {
            $redis = $this->getCacheDriver()->getRedis()->client();
        } catch (\Throwable $e) {
            //当前只支持 redis 缓存
            throw new \Exception('sequin global cache only redis cache is supported!');
        }
        return $redis;
    }

    /**
     * @param $table
     * @param $id
     * @param $cachePrefix
     * @return string
     */
    public function getModelCacheKey(string $table, mixed $val, mixed $keyName = 'id'): string
    {
        // 去除表名
        $keyName = str_replace($table . '.', '', $keyName);
        $cachePrefix = $this->cacheableGlobalConfigCachePrefix;
        return "{$cachePrefix}:{$table}:{$keyName}:{$val}";
    }

    /**
     * 根据软删除条件来过滤数据
     * @param $model
     * @return null
     */
    public function softDeleteStatusToModel($model)
    {
        $softDeleteStatus = $this->getSoftDeleteStatus();
        switch ($softDeleteStatus) {
            case 'without_trashed':
                //剔除已被软删除
                if ($model->trashed()) {
                    return null;
                }
                return $model;
            case 'only_trashed':
                //只获取已软删除
                if ($model->trashed()) {
                    return $model;
                }
                return null;
            case 'with_trashed':
                //不区分软删除
                return $model;
        }
        return $model;
    }
}
