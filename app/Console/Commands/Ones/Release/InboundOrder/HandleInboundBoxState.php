<?php

namespace App\Console\Commands\Ones\Release\InboundOrder;

use App\Helper;
use App\InboundOrder;
use App\InboundOrderBox;
use App\InboundOrderStocktake;
use App\InboundOrderStocktakeItem;
use Illuminate\Console\Command;
use Illuminate\Console\ConfirmableTrait;
use Illuminate\Support\Facades\DB;

// @codingStandardsIgnoreStart
class HandleInboundBoxState extends Command
{
    use ConfirmableTrait;

    protected $signature = 'one:release:inbound-box-state {--save=0}';

    protected $description = '处理头程箱子状态，如果是已上架头程将箱子状态改为已上架';

    public function handle()
    {
        // 生产环境时会进行确认询问
        if (!$this->confirmToProceed()) {
            return;
        }

        $save = (int)$this->option('save');
        if (1 == $save) {
            $this->info('保存数据');
        } else {
            $this->info('不保存数据');
        }

        // 首先查询当前 3个月内的已完成的头程订单
        $query = InboundOrder::query()
            ->where('state', InboundOrder::STATE_ON_SHELVES)
            ->whereColumn('item_count', '!=', 'item_mounted_count')
            ->where('created_at', '<', now()->subMonths(3)->startOfDay());
        $count = $query->count();
        $bar1 = $this->output->createProgressBar($count);

        $query->chunkById(1000, function ($orders) use (&$bar1, $save) {
            // 查询出来的订单 都是计划数量和实到数量不同的， 这种情况下，很有可能有些箱子没有上架，需要处理
            // 首先查出来所有箱子的箱号
            foreach ($orders as $order) {
                $bar1->advance();
                // 去查询头程对应的清点单，获取箱号
                $stocktakeList = InboundOrderStocktake::query()
                    ->where('source_id', $order->id)
                    ->whereIn('source', [
                        InboundOrderStocktake::SOURCE_TYPE_WAREHOUSE_ENTRIES,
                        InboundOrderStocktake::SOURCE_TYPE_BULK_ENTRIES_NON_TRANSPORT
                    ])
                    ->get();
                // 拿不到清点详情，那么则保持原样
                /** @phpstan-ignore-next-line */
                if (empty($stocktakeList)) {
                    continue;
                }
                // 拿取清点详情
                $stocktakeBoxIds = [];
                // 首先查看清点单， 是否有未完成的。这些都是已清点未上架的
                $stocktakeItems = InboundOrderStocktakeItem::query()
                    ->whereIn(
                        'stocktake_id',
                        $stocktakeList->where('status', '<>', InboundOrderStocktake::STATUS_FINISHED)->pluck('id')->toArray()
                    )
                    ->get();
                /** @var InboundOrderStocktakeItem $item */
                foreach ($stocktakeItems as $item) {
                    $stocktakeBoxIds = array_merge($stocktakeBoxIds, explode(',', $item->box_id));
                    $stocktakeBoxIds = array_values(array_unique($stocktakeBoxIds));
                }
                // 这里有一种意外情况，有可能箱子已经上架过了，但是存在某个疑似废弃的清点单，如果按照这样的设置箱子状态的话，也不合适，
                // 查看准备设置清点中的箱子， 有哪些已经清点完毕并且已经上架的了。
                $stocktakeItems = InboundOrderStocktakeItem::query()
                    ->whereIn(
                        'stocktake_id',
                        $stocktakeList->where('status', InboundOrderStocktake::STATUS_FINISHED)->pluck('id')->toArray()
                    )
                    ->get();
                // 这些都是已经上架了的箱子，从已清点中删除
                /** @var InboundOrderStocktakeItem $item */
                foreach ($stocktakeItems as $item) {
                    $stocktakeBoxIds = array_diff($stocktakeBoxIds, explode(',', $item->box_id));
                    $stocktakeBoxIds = array_values($stocktakeBoxIds);
                }
                $boxes = InboundOrderBox::query()
                    ->where('entry_id', $order->id)
                    ->whereIn('boxId', $stocktakeBoxIds)
                    ->get();
                /** @var InboundOrderBox $box */
                foreach ($boxes as $box) {
                    if ($save == 1) {
                        $box->state = InboundOrderBox::STATE_STOCKTAKE;
                        if ($box->isDirty()) {
                            $log = "handleInboundBoxState ";
                            $log .= "仓库：{$order->warehouse_id}，订单ASN：{$order->entryId}，id：{$order->id}，箱子号：{$box->boxId}，现在状态为：{$box->state}，需要修改的状态为：stock_take（已清点）";
                            Helper::writeLog('temp', $log);
                            $box->save();
                        }
                    } else {
                        $this->warn("仓库：{$order->warehouse_id}，订单ASN：{$order->entryId}，id：{$order->id}，箱子号：{$box->boxId}，现在状态为：{$box->state}，需要修改的状态为：stock_take（已清点）");
                    }
                }

                // 接下来找到所有已清点的箱子，除去这些箱子之外的箱子，都应该是等待上架的状态
                $stocktakeBoxIds = [];

                // 拿取清点详情
                $stocktakeItems = InboundOrderStocktakeItem::query()
                    ->whereIn('stocktake_id', $stocktakeList->pluck('id')->toArray())
                    ->get();
                // 拼接已经清点的箱子id
                /** @var InboundOrderStocktakeItem $item */
                foreach ($stocktakeItems as $item) {
                    $stocktakeBoxIds = array_merge($stocktakeBoxIds, explode(',', $item->box_id));
                    $stocktakeBoxIds = array_values(array_unique($stocktakeBoxIds));
                }
                // 拿不到已经清点的箱子则保持原样
                /** @psalm-suppress all */
                if (count($stocktakeBoxIds) == 0) {
                    continue;
                }
                // 去找到还没有清点的箱子，修改对应状态
                $boxes = InboundOrderBox::query()
                    ->where('entry_id', $order->id)
                    ->whereNotIn('boxId', $stocktakeBoxIds)
                    ->get();
                /** @var InboundOrderBox $box */
                foreach ($boxes as $box) {
                    if ($save == 1) {
                        $box->state = InboundOrderBox::STATE_WAIT;
                        if ($box->isDirty()) {
                            $log = "handleInboundBoxState ";
                            $log .= "仓库：{$order->warehouse_id}，订单ASN：{$order->entryId}，id：{$order->id}，箱子号：{$box->boxId}，现在状态为：{$box->state}，需要修改的状态为：waiting_check（等待上架）";
                            Helper::writeLog('temp', $log);
                            $box->save();
                        }
                    } else {
                        $this->warn("仓库：{$order->warehouse_id}，订单ASN：{$order->entryId}，id：{$order->id}，箱子号：{$box->boxId}，现在状态为：{$box->state}，需要修改的状态为：waiting_check（等待上架）");
                    }
                }
            }
        });

        $bar1->finish();
        echo PHP_EOL;

//        if ($save) {
//            DB::table('inbound_order_boxes as b')
//                ->join('inbound_orders as o', 'b.entry_id', '=', 'o.id')
//                ->where('o.state', InboundOrder::STATE_ON_SHELVES)
//                ->where('b.state', '!=', InboundOrderBox::STATE_DISABLED)
//                ->update(['b.state' => InboundOrderBox::STATE_CHECKED]);
//
//            $this->info('批量更新完成！');
//        } else {
//            $count = DB::table('inbound_orders')
//                ->where('state', InboundOrder::STATE_ON_SHELVES)
//                ->count();
//            $this->info("可更新箱子数：{$count}");
//        }
    }
}
// @codingStandardsIgnoreEnd
