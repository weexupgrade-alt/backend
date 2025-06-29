<?php

namespace App\Services\Global\SequinModelGlobalCaching;

use Exception;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Redis;

class FlushQueryCacheObserver
{
    /**
     * Handle the Model "created" event.
     *
     * @param \Illuminate\Database\Eloquent\Model $model
     * @return void
     */
    public function created(Model $model)
    {
        $this->invalidateCache($model);
    }

    /**
     * Handle the Model "updated" event.
     *
     * @param \Illuminate\Database\Eloquent\Model $model
     * @return void
     */
    public function updated(Model $model)
    {
        $this->invalidateCache($model);
    }

    /**
     * Handle the Model "deleted" event.
     *
     * @param \Illuminate\Database\Eloquent\Model $model
     * @return void
     */
    public function deleted(Model $model)
    {
        $this->invalidateCache($model);
    }

    /**
     * Invalidate the cache for a model.
     *
     * @param  $model
     * @return void
     *
     * @throws Exception
     */
    protected function invalidateCache(Model $model): void
    {
        $table = $model->getTable();
        $cacheKeys = [];
        // @phpstan-ignore-next-line
        $columns = $model->getFirstCacheWhereColumn();
        foreach ($columns as $column) {
            $val = $model->getAttributeValue($column);
            // @phpstan-ignore-next-line
            $cacheKeys[] = $model->getModelCacheKey($table, $val, $column);
        }
        // @phpstan-ignore-next-line
        $driver = $model->getGlobalCacheDriver();
        $driver->del($cacheKeys);
    }
}
