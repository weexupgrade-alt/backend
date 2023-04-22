<?php

namespace App\Console\Commands\Manuals\Scan;

use App\BulkStorageBox;
use App\BulkStorageBoxItem;
use App\BulkStorageHistory;
use App\BulkWarehouseStorage;
use App\Helper;
use App\ReturnPlanEntry;
use App\ReturnPlanEntryBox;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Redis;

class ScanBulkWarehousesPutStorageBatch extends Command
{
    public const RESTORE_BULK_PUT_SUCCEED = 'RESTORE_BULK_PUT_SUCCEED';

    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'manuals:scan:bulk-warehouses-put-storage-batch';
    //example:  php artisan manuals:scan:bulk-warehouses-put-storage-batch

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'manuals:scan:bulk-warehouses-put-storage-batch。';

    /**
     * Create a new command instance.
     *
     * @return void
     */
    public function __construct()
    {
        parent::__construct();
    }

    /**
     * Execute the console command.
     * @return void
     * @throws
     */
    public function handle()
    {
        $cacheSucceedIdsKey = static::RESTORE_BULK_PUT_SUCCEED;
        $succeedIds = Redis::smembers($cacheSucceedIdsKey);
        $cacheErrorIdsKey = 'RESTORE_BULK_PUT_ERRORS';
        $errIds = Redis::smembers($cacheErrorIdsKey);
        $allSkipIds = array_merge($succeedIds, $errIds);

        $currentBoxItemId = BulkStorageBoxItem::query()
            ->select('bulk_storage_box_items.id as item_id')
            ->leftJoin('bulk_storage_boxes', 'bulk_storage_box_items.box_id', '=', 'bulk_storage_boxes.id')
            //->where('bulk_storage_box_items.mounted_count', '>', 0)
            ->whereNull('bulk_storage_boxes.deleted_at')
            ->whereNotIn('bulk_storage_box_items.id', $allSkipIds)
            ->orderBy('bulk_storage_box_items.created_at', 'asc')
            ->first();

        if (!$currentBoxItemId) {
            exit('========== END END END ============');
        }
        $currentBoxItem = BulkStorageBoxItem::findOrFail($currentBoxItemId->item_id);

        try {
            Helper::writeLog('bulk_restore_put_storage_batch', 'item id:' . $currentBoxItem->id . '|' . json_encode($currentBoxItem->attributesToArray()));

            $box = $currentBoxItem->box;
            $boxMountedCount = 0;
            foreach ($box->items as $_item) {
                $boxMountedCount += $_item->mounted_count;
            }
            if ($boxMountedCount <= 0) {
                throw new \Exception('box mounted count is 0 | boxId=' . $box->id);
            }
            $container = $box->container;
            $currentHistory = $container->currentHistory();
            if (!is_null($currentHistory->released_at)) {
                throw new \Exception('history released_at found.');
            }
            if (
                $container->source !== $currentHistory->source || $container->type !== $currentHistory->type
                || $container->user_id !== $currentHistory->user_id
            ) {
                if (
                    $container->source === $currentHistory->source
                    && $container->user_id === $currentHistory->user_id
                    && $container->user_id == 81041
                ) { //TODO 硬编码,后面要删除： 如果是81041用户，只是type不同，那就忽略，继续生成
                    Helper::writeLog('error_bulk_restore_put_storage_batch', 'IGNORED:(container data not equal to currentHistory) |' . $currentBoxItem->id . '|' . $box->id);
                } else {
                    throw new \Exception('container data not equal to currentHistory.' . json_encode($container->attributesToArray()) . '|' . json_encode($currentHistory->attributesToArray()));
                }
            }

            switch ($currentHistory->source) {
                case 'return_plan_entry':
                    //第1种退仓的，确认了一个tracking只会退仓上架一次，忽略异常货物那种情况
                    $this->dealForReturnPlan($currentBoxItem, $box, $container, $currentHistory, $succeedIds);
                    break;
                case 'bulk_warehouse_entry':
                    //第2种头程的，也是确认了可以视一个头程只会上一次
                    $this->dealForEntry($currentBoxItem, $box, $container, $currentHistory, $succeedIds);
                    break;
                case 'from_commodity':
                    //第3种小转大，这个肯定是一次只能从一种小包产品转到一种大宗产品，一次操作就一行item数据，因此这一类数据，每个item本身就可以视为一个批次
                    $this->dealForCommodity($currentBoxItem, $box, $container, $currentHistory, $succeedIds);
                    break;
                default:
                    throw new \Exception('wrong source found: ' . $currentHistory->source);
            }

            $this->comment("OK_OK");
        } catch (\Throwable $e) {
            Redis::sadd($cacheErrorIdsKey, $currentBoxItem->id);
            Helper::writeLog('bulk_restore_put_storage_batch', 'ERROR: ' . $currentBoxItem->id . '|' . $e->getMessage() . '|' . $e->getFile() . '|' . $e->getLine());
            Helper::writeLog('error_bulk_restore_put_storage_batch', 'ERROR: ' . $currentBoxItem->id . '|' . $e);
            $this->comment("OK_OK");
        }
    }

    /**
     * @throws \Throwable
     */
    protected function dealForReturnPlan(BulkStorageBoxItem $currentBoxItem, BulkStorageBox $box, BulkWarehouseStorage $container, BulkStorageHistory $currentHistory, $succeedIds)
    {
        \DB::transaction(function () use ($currentBoxItem, $box, $container, $currentHistory, $succeedIds) {
            if ($box->id === 3479 && $container->user_id === 81041) {  //TODO 硬编码，要删除。
                $returnEntry = ReturnPlanEntry::withTrashed()->where('id', 1658)->first();
                Helper::writeLog('error_bulk_restore_put_storage_batch', 'IGNORED:(ReturnPlanEntryBox more than 1 by tracking) |' . $currentBoxItem->id . '|' . $box->id);
            } else {
                //退仓BOX查找是否有多个tacking，有就不行
                $count = ReturnPlanEntryBox::query()->where('trackingNumber', $box->tracking_no)->count();
                if ($count > 1) {
                    throw new \Exception('ReturnPlanEntryBox more than 1 by tracking |' . $box->tracking_no);
                }

                $returnEntryBox = $box->belongsTo(ReturnPlanEntryBox::class, 'tracking_no', 'trackingNumber')->first();
                if (!$returnEntryBox) {
                    throw new \Exception('can not find returnPlanEntry by tracking_no.' . $box->tracking_no);
                }
                $returnEntry = ReturnPlanEntry::withTrashed()->where('id', $returnEntryBox->entry_id)->first();
            }
            Helper::writeLog('bulk_restore_put_storage_batch', 'BY ReturnPlanEntry, id:' . $returnEntry->id);

            $boxItems = $box->items;
            foreach ($boxItems as $item) {
                //验证多方user_id是否一致
                if (
                    $item->commodity->user_id !== $currentHistory->user_id
                    || $currentHistory->user_id !== $returnEntry->user_id
                ) {
                    throw new \Exception('box item user_id, history user_id, returnEntry user_id, some is not equal. |' . $item->id . '|' . $currentHistory->id . '|' . $returnEntry->id);
                }
            }
            list($putOnAt, $lastExecuted) = $this->validAllBoxItemsCommon($boxItems, $succeedIds);

            //保存数据
            $this->validBatch($currentBoxItem, $container, $currentHistory, $returnEntry->id, $putOnAt, $lastExecuted);
            foreach ($boxItems as $_oneItem) {
                $this->logOneItemSucceed($_oneItem);
            }
        });
    }

    /**
     * @throws \Throwable
     */
    protected function dealForEntry(BulkStorageBoxItem $currentBoxItem, BulkStorageBox $box, BulkWarehouseStorage $container, BulkStorageHistory $currentHistory, $succeedIds)
    {
        if (
            strlen($box->tracking_no) !== 38
            || substr($box->tracking_no, 0, 23) !== 'bulk_warehouse_entry-BA'
        ) {
            throw new \Exception('tracking_no not in strict format for entryId.' . $box->tracking_no);
        }

        \DB::transaction(function () use ($currentBoxItem, $box, $container, $currentHistory, $succeedIds) {
            if (!($entry = $box->entry())) {
                //$entry = BulkWarehouseEntry::withTrashed()->where('entryId', substr($box->tracking_no, 21))->first();
                throw new \Exception('can not find entry by tracking_no.' . $box->tracking_no);
            }
            Helper::writeLog('bulk_restore_put_storage_batch', 'BY WarehouseEntry, id:' . $entry->id);

            //验证多方warehouse_id是否一致
            if ($container->warehouse_id !== $entry->warehouse_id) {
                throw new \Exception('container warehouse_id, entry warehouse_id, some is not equal. |' . $container->id . '|' . $entry->id);
            }

            //根据头程找到所有的box，给其下所有的boxItem创建同一个批次
            $boxListByEntry = BulkStorageBox::query()
                ->where('tracking_no', $box->tracking_no)
                ->whereNull('deleted_at')
                ->get();

            $finalItemList = new Collection();
            foreach ($boxListByEntry as $_storageBox) {
                if ($_storageBox->container->source !== $currentHistory->source) {
                    throw new \Exception('other box container source not = current history source.' . $_storageBox->id);
                }
                $_boxItems = $_storageBox->items;
                foreach ($_boxItems as $item) {
                    //验证多方user_id是否一致
                    if (
                        $item->commodity->user_id !== $currentHistory->user_id
                        || $currentHistory->user_id !== $entry->user_id
                    ) {
                        throw new \Exception('box item user_id, history user_id, entry user_id, some is not equal. |' . $item->id . '|' . $currentHistory->id . '|' . $entry->id);
                    }
                }
                $finalItemList = $finalItemList->merge($_boxItems);
            }

            list($finalPutOnAt, $finalLastExecuted) = $this->validAllBoxItemsCommon($finalItemList, $succeedIds);

            $this->validBatch($currentBoxItem, $container, $currentHistory, $entry->id, $finalPutOnAt, $finalLastExecuted);

            foreach ($finalItemList as $_oneItem) {
                $this->logOneItemSucceed($_oneItem);
            }
        });
    }


    /**
     * @throws \Throwable
     */
    protected function dealForCommodity(BulkStorageBoxItem $currentBoxItem, BulkStorageBox $box, BulkWarehouseStorage $container, BulkStorageHistory $currentHistory, $succeedIds)
    {
        \DB::transaction(function () use ($currentBoxItem, $box, $container, $currentHistory, $succeedIds) {
            if (!($bulkCommodity = $currentBoxItem->commodity)) {
                throw new \Exception('can not find bulk commodity by boxItem.' . $currentBoxItem->commodity_id);
            }
            Helper::writeLog('bulk_restore_put_storage_batch', 'BY Commodity, bulkCommodity id:' . $bulkCommodity->id);

            if ($bulkCommodity->user_id !== $container->user_id || $bulkCommodity->user_id !== $currentHistory->user_id) {
                throw new \Exception('bulkCommodity user_id, container user_id, history user_id, some is not equal.' . $bulkCommodity->id . '|' . $container->id . '|' . $currentHistory->id);
            }

            $putOnAt = $currentBoxItem->put_on_at;
            if (!$putOnAt) {
                throw new \Exception('put on at is null while deal for commodity.');
            }
            $lastExecuted = $currentBoxItem->last_executed_at;
            $sourceId = null;

            $this->validBatch($currentBoxItem, $container, $currentHistory, $sourceId, $putOnAt, $lastExecuted);

            $this->logOneItemSucceed($currentBoxItem);
        });
    }

    /**
     * @throws
     */
    protected function validAllBoxItemsCommon($allBoxItems, $succeedIds)
    {
        $putOnAt = null;
        $lastExecuted = null;
        foreach ($allBoxItems as $item) {
            //(好像不用，因为视为同一个批次？)验证如果item有一个以上是时间间隔了几个小时以上的，那么应该抛错中断。

            //验证如果有一个item有了batch id，那么就抛错
            if (in_array($item->id, $succeedIds)) {
                throw new \Exception('an boxItem already has batch id : ' . $item->id);
            }

            //赋值给lastExecutedAt。取最晚的时间
            $parsedItemExecutedAt = Carbon::parse($item->last_executed_at);
            if (is_null($lastExecuted)) {
                $lastExecuted = $item->last_executed_at;
            } elseif (Carbon::parse($lastExecuted) < $parsedItemExecutedAt) {
                $lastExecuted = $item->last_executed_at;
            }

            //赋值给putOnAt。取最早的时间
            $parsedItemPutOnAt = Carbon::parse($item->put_on_at);
            if (is_null($putOnAt)) {
                $putOnAt = $item->put_on_at;
            } elseif (Carbon::parse($putOnAt) > $parsedItemPutOnAt) {
                $putOnAt = $item->put_on_at;
            }
        }

        return [$putOnAt, $lastExecuted];
    }

    /**
     * @throws
     */
    protected function validBatch(BulkStorageBoxItem $currentBoxItem, BulkWarehouseStorage $container, BulkStorageHistory $currentHistory, $sourceId, $putOnAt, $lastExecutedAt)
    {
        if (!is_null($putOnAt) && !Carbon::parse($putOnAt)) {
            throw new \Exception('putOnAt is not datetime.' . $putOnAt);
        }
        if (!is_null($lastExecutedAt) && !Carbon::parse($lastExecutedAt)) {
            throw new \Exception('lastExecutedAt is not datetime.' . $lastExecutedAt);
        }
    }

    protected function logOneItemSucceed(BulkStorageBoxItem $boxItem)
    {
        $cacheSucceedIdsKey = static::RESTORE_BULK_PUT_SUCCEED;
        Redis::sadd($cacheSucceedIdsKey, $boxItem->id);
        Helper::writeLog('bulk_restore_put_storage_batch', 'Succeed to item: ' . $boxItem->id);
    }
}
