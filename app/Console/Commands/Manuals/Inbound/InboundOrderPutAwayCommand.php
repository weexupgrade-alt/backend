<?php

namespace App\Console\Commands\Manuals\Inbound;

use App\AdminUser;
use App\Helper;
use App\InboundOrder;
use App\InboundOrderStocktake;
use App\InboundOrderStocktakeItem;
use App\Services\Business\Inventory\StorageManager\ShelvesManager;
use App\Services\Business\Inventory\StorageManager\StorageManager;
use App\WarehouseStorage;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class InboundOrderPutAwayCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'manual:inbound-order-put-away {--ASN=0} {--storage-area=}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = '手动入库单上架';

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
     *
     * @return int
     */
    public function handle()
    {

        $ASN = $this->option('ASN');
        $storageArea = $this->option('storage-area');

        if (!$storageArea || !in_array($storageArea, ['rack', 'stack'])) {
            $this->error('请输入首次上架优先上架区域：rack 或 stack ');
            return 1;
        }

        $entry = InboundOrder::query()->where('entryId', $ASN)->first();
        if (!$entry) {
            $this->error('入库单不存在');
            return 1;
        }

        $id = $entry->id;


        $stockTakes = InboundOrderStocktake::query()->where('source_id', $id)->where('status', 'wait_put')->get();

        if (count($stockTakes) == 0) {
            $this->error('没有需要上架的清点单');
            return 1;
        }

        auth('admin')->login(AdminUser::oldest()->first()); // 因为在 ShelvesManager 需要读取管理员的 id , 所以这里登录一个管理员

        foreach ($stockTakes as $stockTake) {
            $stockTakeId = $stockTake->id;
            $isTransport = false;
            // 查询所有清点详情
            $stockTakeItems = InboundOrderStocktakeItem::query()
                ->where('stocktake_id', $stockTakeId)
                ->get();

            $shelvesData = [];

            // 继续整理出来所有产品数据，将其产品数据汇总
            $source = $stockTake->source;
            $warehouseId = $stockTakeItems->first()->warehouse_id;
            // 开始循环整理所有数据
            $shelvesPreData = $stockTakeItems->groupBy('commodity_id')->map(function ($items) {
                $first = $items->first();
                $first->count = $items->sum('count');
                return $first;
            })->values();

            foreach ($shelvesPreData as $stockTakeItem) {
                $manager = new ShelvesManager("", $stockTakeItem->commodity_id, $warehouseId, $stockTakeItem->count, $source, $stockTakeItem->commodity_id);
                $shelvesStorageInfo = $manager->shelvesStorageInfo();
                foreach ($shelvesStorageInfo as $key => $info) {
                    $shelvesStorageInfo[$key]['stock_count'] = $stockTakeItem->count;
                    $shelvesStorageInfo[$key]['stocktake_item_id'] = $stockTakeItem->id;
                }
                $shelvesData = array_merge_recursive($shelvesData, $shelvesStorageInfo);
            }

            foreach ($shelvesData as $k => &$shelve) {
                $shelve['count'] = $shelve['need_count'] ? $shelve['need_count'] : $shelve['stock_count'];
                if (!$shelve['maxcount']) {
                    $shelve['maxcount'] = $shelve['count'];
                    // 如果首次上架，且maxcount=0，选择脚本指定的储位区域
                    if ($shelve['storage_area'] != $storageArea) {
                        unset($shelvesData[$k]);
                    }
                }
            }

            print_r($shelvesData);

            if (!$this->confirm('请仔细检查上架数据，确认上架?')) {
                return 1;
            }
            // 执行上架操作之前，锁定准备上架的这批储位
            $storageManager = new StorageManager();
            $storageNumberList = $storageManager->getPutAwayContainerAndArea($shelvesData);
            // 查看 是否有其他管理员正在执行上架操作
            $storageManager->batchStorageIsLock($storageNumberList, $entry->warehouse_id);

            try {
                DB::transaction(function () use (
                    &$res,
                    $storageManager,
                    $storageNumberList,
                    $entry,
                    $shelvesData,
                    $stockTakeId,
                    $isTransport
                ) {
                    // 进行尝试占用的判断，查看这批上架是否符合规范
                    WarehouseStorage::tryHoldJudge($shelvesData, $entry->warehouse_id, $isTransport);
                    // 储位排他锁
                    $storageManager->exclusiveBatchStorageLock(
                        StorageManager::SOURCE_TYPE_PUTAWAY,
                        $entry->id,
                        InboundOrder::class,
                        auth('admin')->user()->id,
                        $entry->warehouse_id,
                        $shelvesData,
                        $isTransport,
                    );
                    $res = $entry->runCharge([$shelvesData, $stockTakeId, $isTransport]);

                    // 解除储位锁定
                    $storageManager->batchStorageDeleteLock(
                        $storageNumberList,
                        $entry->warehouse_id,
                        StorageManager::SOURCE_TYPE_PUTAWAY
                    );
                });
            } catch (\Throwable $e) {
                // 解除储位锁定
                $storageManager->batchStorageDeleteLock(
                    $storageNumberList,
                    $entry->warehouse_id,
                    StorageManager::SOURCE_TYPE_PUTAWAY
                );
                // 记录下系统级异常错误信息
                if ($e instanceof \Exception) {
                    Helper::writeLog(
                        'warehouse_3_0_error_info',
                        json_encode(['小包头程上架异常', $e->getMessage(), $e->getTraceAsString()])
                    );
                }
                throw $e;
            }
        }

        $this->info("上架成功");

        return 0;
    }
}
