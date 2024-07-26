<?php

namespace App\Console\Commands\Manuals\CommodityMerge;

use App\Exceptions\LogicException;
use App\Services\CommodityMerge\BaseData;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

class DeleteDeadLockCommand extends Command
{
    protected $signature = "manuals:commodity-merge:delete-dead-lock {--commodityId=}";

    protected $description = '删除可能的原因造成的死锁';

    public function handle()
    {
        $commodityId = $this->option('commodityId', null);
        if (empty($commodityId)) {
            throw new LogicException('没有传入参数：commodityId');
        }
        $key = vsprintf(BaseData::COMMODITY_MERGE_LOCK_FOR_COMMODITY_ID, [$commodityId]);
        if (Cache::get($key)) {
            Cache::forget($key);
            $this->info('删除锁成功，Key：' . $key);
        } else {
            $this->info($key);
            $this->info('对应的锁不存在');
        }
    }
}
