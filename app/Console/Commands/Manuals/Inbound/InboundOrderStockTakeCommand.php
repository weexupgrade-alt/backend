<?php

namespace App\Console\Commands\Manuals\Inbound;

use App\AdminUser;
use App\InboundOrder;
use App\InboundOrderStocktake;
use App\Services\Business\Inventory\StockTakeManager\StockTakeManager;
use App\Services\Business\Inventory\StockTakeManager\WarehouseEntriesStockTakeManager;
use Illuminate\Console\Command;

class InboundOrderStockTakeCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'manual:inbound-order-stock-take {--ASN=0}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = '手动清点入库单';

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
        $inboundOrder = InboundOrder::query()->where('entryId', $ASN)->first();
        if (!$inboundOrder) {
            $this->error('入库单不存在');
            return 1;
        }

        $id = $inboundOrder->id;

        $warehouseEntry = InboundOrder::query()
            ->withTrashed()
            ->with([
                'boxes' => function ($q) {
                    $q->orderBy('id', 'asc');
                },
                'boxes.items.commodity' => function ($query) {
                    $query->withoutGlobalScope(
                        \App\Scopes\DataAccessScope::class
                    );
                }
            ])
            ->where(['id' => $id])
            ->first();

        $commodities = [];
        if ($warehouseEntry) {
            /**
             * 若是超大头程有上千个箱子，但实际对应产品不多，需要单独统计产品是否是首次入库
             * 否则按箱子->产品的顺序遍历，会因数据量过大而超时
             */
            $commodityItems = $warehouseEntry->items()->get()->unique('commodity_id');
            $isFirstEntryMap = [];
            foreach ($commodityItems as $item) {
                $isFirstEntryMap[$item->commodity_id] = $item->getSingletonIsFirstEntry();
            }
            $warehouseEntry->boxes->each(function ($box) use ($isFirstEntryMap, &$commodities) {
                $box->items->each(function ($item) use ($isFirstEntryMap, &$commodities, $box) {
                    if (!isset($commodities[$item->commodity_id])) {
                        $commodities[$item->commodity_id] = [];
                        $commodities[$item->commodity_id]['id'] = $item->commodity_id;
                        $commodities[$item->commodity_id]['box_id'] = [];
                        $commodities[$item->commodity_id]['count'] = 0;
                        $commodities[$item->commodity_id]['unqualified_count'] = 0;
                    }
                    $commodities[$item->commodity_id]['box_id'][] = $box->boxId;
                    $commodities[$item->commodity_id]['count'] += $item['count']; //累加数量

                    // 单独统计商品是否是首次入库
                    $item['isFirstEntry'] = $isFirstEntryMap[$item->commodity_id] ?? true;
                    if ($item['isFirstEntry']) {
                        // ! 注意，可以在这里调整尺寸策略
                        $commodities[$item->commodity_id]['height'] = $item->commodity->height;
                        $commodities[$item->commodity_id]['width'] = $item->commodity->width;
                        $commodities[$item->commodity_id]['length'] = $item->commodity->length;
                        $commodities[$item->commodity_id]['weight'] = $item->weight;
                    }
                });
            });
        }

        foreach ($commodities as &$commodity) {
            $commodity['box_id'] = implode(',', $commodity['box_id']);
        }

        print_r($commodities);

        if (!$this->confirm('请仔细检查清点数据，确认清点?')) {
            return 1;
        }

        $boxes = null;
        $sourceId = $id;
        $sourceType = 'bulk_entries_non_transport';
        $containerStandard = null;
        $hasLiveUnloadingCharge = null;
        $tracking = null;
        // 机器人清点任务部分在机器人上架中处理，此处为人工（非机器人）清点部分
        $isRobotJob = false;
        // 参数越来越多，以后针对于个别的清点类型需要的参数，放到$params里面来进行传递
        $params = [
            'is_truck' => null,
            'is_inbound_first' => null,
        ];

        auth('admin')->login(AdminUser::oldest()->first()); // 因为在 ShelvesManager 需要读取管理员的 id , 所以这里登录一个管理员

        try {
            /** @var StockTakeManager $managerClass */
            $managerClass = InboundOrderStocktake::getStockTakeManager($sourceType);
            /** @var WarehouseEntriesStockTakeManager $manager */
            $manager = new $managerClass(
                $commodities,
                $sourceType,
                $sourceId,
                $containerStandard,
                $hasLiveUnloadingCharge,
                $isRobotJob,
                $boxes,
                $tracking,
                $params
            );
            $res = $manager->stockTake();

            $this->info("清点成功");
        } catch (\LogicException $e) {
            $this->error("清点失败");
            echo $e->getMessage();
        }

        return 0;
    }
}
