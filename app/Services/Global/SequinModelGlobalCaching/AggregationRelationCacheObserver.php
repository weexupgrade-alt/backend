<?php

namespace App\Services\Global\SequinModelGlobalCaching;

use App\Helper;
use App\Services\Internal\Notify\Feishu;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Redis;

class AggregationRelationCacheObserver
{
    /**
     * Handle the Model "creating" event.
     *
     * @param \Illuminate\Database\Eloquent\Model $model
     * @return void
     */
    public function creating(Model $model)
    {
        $this->invalidateCache($model);
    }

    /**
     * Handle the Model "updating" event.
     *
     * @param \Illuminate\Database\Eloquent\Model $model
     * @return void
     */
    public function updating(Model $model)
    {
        $this->invalidateCache($model);
    }

    /**
     * Handle the Model "deleting" event.
     *
     * @param \Illuminate\Database\Eloquent\Model $model
     * @return void
     */
    public function deleting(Model $model)
    {
        $this->invalidateCache($model);
    }

    /**
     * Invalidate the cache for a model.
     *
     * @param Model $model
     * @return bool
     */
    protected function invalidateCache(Model $model): bool
    {
        // @codingStandardsIgnoreStart
        try {
            $cacheKeys = [];
            if (method_exists($model, 'observerSequinGlobalCacheKeys')) {
                $modelKeys = call_user_func_array([$model, 'observerSequinGlobalCacheKeys'], [$model]);
                foreach ($modelKeys as $keys) {
                    $cacheKeys[] = $keys;
                }
                if (!empty($cacheKeys)) {
                    Redis::del($cacheKeys);
                }
            }
        } catch (\Throwable $e) {
            $sendMessage = "全局缓存清理观察者方法invalidateCache异常,message:" . $e->getMessage() . ',file:' . $e->getFile() . ",trace:" . $e->getTraceAsString();
            Helper::writeLog('tmp', $sendMessage, 'error');
            Feishu::sendNotifyText($sendMessage, Feishu::LEVEL_ERROR, []);
        }
        // @codingStandardsIgnoreEnd
        return true;
    }
}
