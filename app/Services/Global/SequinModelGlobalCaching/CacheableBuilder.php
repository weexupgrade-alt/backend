<?php

namespace App\Services\Global\SequinModelGlobalCaching;

use App\Helper;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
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
     * Indicate that the query results should be cached.
     * @param bool $cacheValueCompare 是否对比缓存结果
     * @param bool $useCacheResult 是否返回缓存结果
     * @return $this
     */
    public function useGlobalCacheFor(bool $cacheValueCompare = false, bool $useCacheResult = true): static
    {
        $this->avoidCache = false;
        $this->cacheableGlobalConfigEnabled = true;
        $this->cacheableGlobalConfigCheckCacheValueCompare = $cacheValueCompare;
        $this->cacheableGlobalConfigUseCacheResult = $useCacheResult;
        return $this;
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

    private function useHaveGlobalCache(): bool
    {
        if (!$this->cacheableGlobalConfigEnabled) {
            return false;
        }
        if ($this->avoidCache) {
            return false;
        }
        return true;
    }

    private function useHaveGlobalCacheResult(): bool
    {
        if ($this->cacheableGlobalConfigUseCacheResult) {
            return true;
        }
        return false;
    }

    private function checkCacheValueCompare(): bool
    {
        if ($this->cacheableGlobalConfigCheckCacheValueCompare) {
            return true;
        }
        return false;
    }


    /**
     * @psalm-suppress InvalidReturnType
     */
    public function find($id, $columns = ['*'])
    {
        if (!$this->useHaveGlobalCache()) {
            return parent::find($id, $columns);
        }
        try {
            $cacheResult = $this->findGlobalCache($id, $columns);
            // 使用缓存结果&&不对比结果&&缓存结果存在值
            if ($this->useHaveGlobalCacheResult() && !$this->checkCacheValueCompare() && !is_bool($cacheResult)) {
                /**
                 * @psalm-suppress InvalidReturnStatement
                 */
                return $cacheResult;
            }
            $dbResult = parent::find($id, $columns);
            //对比结果一致性
            if ($cacheResult) {
                if ($dbResult) {
                    // @phpstan-ignore-next-line
                    $dbResult->setNewGlobalCacheQueryLog($cacheResult->getGlobalCacheQueryLog());
                    // @phpstan-ignore-next-line
                    $dbResult->setIsQueryGlobalCacheable($cacheResult->getIsQueryGlobalCacheable());
                }
                $this->compareOneCacheValue($cacheResult->toArray(), !$dbResult ? null : $dbResult->toArray());
            } elseif ($dbResult) {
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
        //缓存存在值&&配置了返回使用缓存的结果
        if ($this->useHaveGlobalCacheResult() && !is_bool($cacheResult)) {
            /**
             * @psalm-suppress InvalidReturnStatement
             */
            return $cacheResult;
        }
        return $dbResult;
    }


    /**
     * @psalm-suppress InvalidNullableReturnType
     */
    public function findMany($ids, $columns = ['*'])
    {
        if (!$this->useHaveGlobalCache()) {
            return parent::findMany($ids, $columns);
        }
        try {
            $cacheResults = $this->findManyGlobalCache($ids, $columns);
            // 使用缓存结果&&不对比结果&&缓存结果存在值
            if ($this->useHaveGlobalCacheResult() && !$this->checkCacheValueCompare() && !is_bool($cacheResults)) {
                /**
                 * @psalm-suppress NullableReturnStatement
                 */
                return $cacheResults;
            }
            $dbResults = parent::findMany($ids, $columns);
            if ($cacheResults && !$cacheResults->isEmpty()) {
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
        //缓存存在值&&配置了返回使用缓存的结果
        if ($this->useHaveGlobalCacheResult() && !is_bool($cacheResults)) {
            /**
             * @psalm-suppress NullableReturnStatement
             */
            return $cacheResults;
        }
        return $dbResults;
    }

    public function first($columns = ['*'])
    {
        if (!$this->useHaveGlobalCache()) {
            return parent::first($columns);
        }
        try {
            $cacheResult = $this->firstGlobalCache($columns);
            // 使用缓存结果&&不对比结果&&缓存结果存在值
            if ($this->useHaveGlobalCacheResult() && !$this->checkCacheValueCompare() && !is_bool($cacheResult)) {
                return $cacheResult;
            }
            $dbResult = parent::first($columns);
            if ($cacheResult) {
                if ($dbResult) {
                    // @phpstan-ignore-next-line
                    $dbResult->setNewGlobalCacheQueryLog($cacheResult->getGlobalCacheQueryLog());
                    // @phpstan-ignore-next-line
                    $dbResult->setIsQueryGlobalCacheable($cacheResult->getIsQueryGlobalCacheable());
                }
                // @phpstan-ignore-next-line
                $this->compareOneCacheValue($cacheResult->toArray(), !$dbResult ? null : $dbResult->toArray());
            } elseif ($dbResult) {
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
        //缓存存在值&&配置了返回使用缓存的结果
        if ($this->useHaveGlobalCacheResult() && !is_bool($cacheResult)) {
            return $cacheResult;
        }
        return $dbResult;
    }


    public function get($columns = ['*'])
    {
        if (!$this->useHaveGlobalCache()) {
            return parent::get($columns);
        }
        try {
            $cacheResults = $this->getGlobalCache($columns);
            // 使用缓存结果&&不对比结果&&缓存结果存在值
            if ($this->useHaveGlobalCacheResult() && !$this->checkCacheValueCompare() && !is_bool($cacheResults)) {
                return $cacheResults;
            }
            $dbResults = parent::get($columns);
            if ($cacheResults && !$cacheResults->isEmpty()) {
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
        //缓存存在值&&配置了返回使用缓存的结果
        if ($this->useHaveGlobalCacheResult() && !is_bool($cacheResults)) {
            return $cacheResults;
        }
        return $dbResults;
    }

    /**
     * Find a model by its primary key.
     *
     * @param mixed $id
     * @param array $columns
     * @return \Illuminate\Database\Eloquent\Model|\Illuminate\Database\Eloquent\Collection|static[]|static|null|bool
     */
    public function findGlobalCache($id, $columns = ['*'])
    {
        if (!$this->isFindNoMoreWhereAndUseCache()) {
            return false;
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
                $data = $this->setJsonArrayCastAttribute($model, $data);
                $model->setRawAttributes($data['record']);
                $model->exists = true;
                $model->syncOriginal(); // 手动同步 $original
                if ($this->cacheableGlobalConfigCacheQueryLog) {
                    // @phpstan-ignore-next-line
                    $model->setGlobalCacheQueryLog([$cacheKey => $data]);
                }
                // @phpstan-ignore-next-line
                $model->setIsQueryGlobalCacheable();
                $log = $cacheKey . '-use_cache_result:' . var_export(config('sequin_global_cache.use_cache_result'), true);
                Helper::writeLog('sequin_model_global_cache_keys', $log, "info", -1);
                //同时检查是否有软删除判断
                return $this->softDeleteStatusToModel($model);
            }
        }
        return false;
    }

    /**
     * Find multiple models by their primary keys.
     *
     * @param \Illuminate\Contracts\Support\Arrayable|array $ids
     * @param array $columns
     * @return \Illuminate\Support\Collection|null|bool
     */
    public function findManyGlobalCache($ids, $columns = ['*'])
    {
        if (!$this->isFindNoMoreWhereAndUseCache()) {
            return false;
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
                return false;
            }
            $data = json_decode($cacheVal, true);
            if (isset($data['record'])) {
                // 如果指定了 $columns，过滤字段
                if ($columns !== ['*']) {
                    $data['record'] = Arr::only($data['record'], $columns);
                }
                $model = $this->model->newInstance();
                $data = $this->setJsonArrayCastAttribute($model, $data);
                $model->setRawAttributes($data['record']);
                $model->exists = true;
                $model->syncOriginal(); // 手动同步 $original
                if ($this->cacheableGlobalConfigCacheQueryLog) {
                    // @phpstan-ignore-next-line
                    $model->setGlobalCacheQueryLog([$cacheKeys[$mGetKey] => $data]);
                }
                // @phpstan-ignore-next-line
                $model->setIsQueryGlobalCacheable();
                $log = $cacheKeys[$mGetKey] . '-use_cache_result:' . var_export(config('sequin_global_cache.use_cache_result'), true);
                Helper::writeLog('sequin_model_global_cache_keys', $log, "info", -1);
                $results->push($this->softDeleteStatusToModel($model));
            } else {
                return false;
            }
        }
        if ($results->isNotEmpty()) {
            return $results;
        }
        return false;
    }


    /**
     * Execute the query and get the first result.
     *
     * @param array|string $columns
     * @return \Illuminate\Database\Eloquent\Model|object|static|null|bool
     */
    public function firstGlobalCache($columns = ['*'])
    {
        if (!$this->isFirstNoMoreWhereAndUseCache()) {
            return false;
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
                        $data = $this->setJsonArrayCastAttribute($model, $data);
                        $model->setRawAttributes($data['record']);
                        $model->exists = true;
                        $model->syncOriginal(); // 手动同步 $original
                        if ($this->cacheableGlobalConfigCacheQueryLog) {
                            // @phpstan-ignore-next-line
                            $model->setGlobalCacheQueryLog([$cacheKey => $data]);
                        }
                        // @phpstan-ignore-next-line
                        $model->setIsQueryGlobalCacheable();
                        $log = $cacheKey . '-use_cache_result:' . var_export(config('sequin_global_cache.use_cache_result'), true);
                        Helper::writeLog('sequin_model_global_cache_keys', $log, "info", -1);
                        //检查是否已被软删除
                        return $this->softDeleteStatusToModel($model);
                    }
                }
            }
        }
        return false;
    }

    public function getGlobalCache($columns = ['*'])
    {
        $whereValues = $this->isGetNoMoreWhereAndUseCache();
        if (!$whereValues) {
            return false;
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
                return false;
            }
            $data = json_decode($mGetVal, true);
            if (isset($data['record'])) {
                // 如果指定了 $columns，过滤字段
                if ($columns !== ['*']) {
                    $data['record'] = Arr::only($data['record'], $columns);
                }
                $model = $this->model->newInstance();
                $data = $this->setJsonArrayCastAttribute($model, $data);
                $model->setRawAttributes($data['record']);
                $model->exists = true;
                $model->syncOriginal(); // 手动同步 $original
                if ($this->cacheableGlobalConfigCacheQueryLog) {
                    // @phpstan-ignore-next-line
                    $model->setGlobalCacheQueryLog([$cacheKeys[$mGetKey] => $data]);
                }
                // @phpstan-ignore-next-line
                $model->setIsQueryGlobalCacheable();
                $log = $cacheKeys[$mGetKey] . '-use_cache_result:' . var_export(config('sequin_global_cache.use_cache_result'), true);
                Helper::writeLog('sequin_model_global_cache_keys', $log, "info", -1);
                //检查是否已被软删除
                $result->push($this->softDeleteStatusToModel($model));
            } else {
                return false;
            }
        }
        if ($result->isNotEmpty()) {
            return $result;
        }
        return false;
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

    /**
     *  设置 json 数组类型 cast字段转成字符串，方便cast类型字段的转换
     * @param $model
     * @param array $dataRecord
     * @return array
     */
    private function setJsonArrayCastAttribute($model, array $dataRecord): array
    {
        foreach ($model->getCasts() as $key => $value) {
            if (in_array($value, ['array', 'json']) && isset($dataRecord['record'][$key])) {
                $dataRecord['record'][$key] = json_encode($dataRecord['record'][$key]);
            }
        }
        return $dataRecord;
    }
}
