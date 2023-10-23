<?php

namespace App\Console\Commands\Manuals;

use App\BulkWarehouseEntryBox;
use App\Commodity;
use App\Helper;
use App\InventoryLog;
use App\WarehouseEntry;
use App\WarehouseEntryBoxItem;
use App\WarehousesStorageCommodity;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Redis;

/**
 * note:任何时候调用此脚本，都应当审视代码，并确认逻辑仍然适用
 * 作用:
 * - 通过对比头程信息，和其已上架的批次信息，来确定多上架/少上架/未上架 的数量
 * - 对于多上架/少上架，通过零星上下架来处理
 * - 对于未上架，则走头程上架
 * 注意:同一个头程，不要运行第二次，否则会对多上架/少上架 数量，再次进行零星上下架
 *
 *
 * @deprecated 2023-09-22 因为储位 3.0 带来的变化，此脚本已经不适用了，需要大量调整。
 * 先注释掉，如果以后仍有此需求，再进行重写。
 */
class PutAwayWarehouseEntry extends Command
{
    # 参数: entryId: 头程id ，即 O8xxxxxxxxx
    # hasLiveUnloadingCharge 当场卸柜费，true/false，如果为整柜且有当场卸柜费，则需要传 true。 否则可以不传
    # containerStandard 货柜规则，如果为整柜，则必传，否则不传
    protected $signature = 'manual:full-putaway-warehouse-entry {--entryId=} {--hasLiveUnloadingCharge=false} {--containerStandard=}';

    protected $description = '把一个小包头程完整上架';

//    private function infoAndLog($message)
//    {
//        $entryId = $this->option('entryId');
//        $message = "entryId: {$entryId} " . $message;
//        $this->line($message);
//        Helper::writeLog('full-putaway-warehouse-entry', $message);
//    }
//
//    public function check($entryId, $containerStandard)
//    {
//        if (!$entryId) {
//            $this->error('请输入 entryId');
//            return false;
//        }
//        $entry = WarehouseEntry::where('entryId', $entryId)->first();
//        if (!$entry) {
//            $this->error('未找到对应的入库单，请核对');
//            return false;
//        }
//        if ($entry->entry_type == WarehouseEntry::TYPE_FULL && empty($containerStandard)) {
//            $this->error('整柜必填 containerStandard');
//            return false;
//        }
//        // 用 redis 记录并校验一下，确保一个头程，不会跑第二次
//        if (Redis::sismember('full-putaway-warehouse-entry', $entryId)) {
//            $this->error('该头程已经跑过了，请不要重复运行');
//            return false;
//        }
//        return $entry;
//    }
//
//    public function handle(): void
//    {
//        $hasLiveUnloadingCharge = $this->option('hasLiveUnloadingCharge');
//        $containerStandard = $this->option('containerStandard');
//        $entryId = $this->option('entryId');
//
//        // 0,找到头程， 并做一些校验
//        $entry = $this->check($entryId, $containerStandard);
//        if (!$entry) {
//            return;
//        }
//
//        // 1, 统计该头程，包含哪些商品，极其数量
//        $itemsGroupByCommodity = WarehouseEntryBoxItem::whereIn('box_id', function ($query) use ($entry) {
//                $query->select('id')
//                    ->from('warehouse_entry_boxes')
//                    ->where('entry_id', $entry->id);
//        })->get()->groupBy('commodity_id');
//
//        // 2, 遍历每个商品，找到对应的批次，对比头程和已上架的数量，再决定如何操作
//        \DB::transaction(function () use ($hasLiveUnloadingCharge, $containerStandard, $entry, $itemsGroupByCommodity) {
// //包裹在事务里面，有任意异常，都会回滚
//            $itemsGroupByCommodity->each(function ($items) use ($containerStandard, $hasLiveUnloadingCharge, $entry) {
//                $batch = WarehousesStorageCommodity::where('commodity_id', $items->first()->commodity_id)
//                    ->where('remark', $entry->entryId)->get();
//                /** @var Commodity $commodity */
//                $commodity = Commodity::find($items->first()->commodity_id);
//                $this->infoAndLog("对比 {$commodity['SKU']} - {$commodity['barCode']} 上架数量，应上架：{$items->sum('count')}，实际上架：{$batch->sum('count')}");
//                if ($batch->count() === 0) { //走头程上架
//                    $this->infoAndLog("{$commodity['SKU']} - {$commodity['barCode']} 未上架, 走头程上架");
//                    $entry->runCharge([[[
//                        'id' => $commodity->id,
//                        'count' => $items->sum('count'),
//                        'unqualified_count' => 0,
//                        'boxid' => $items->first()->box_id
//                    ]], $containerStandard, $hasLiveUnloadingCharge]);
//                } elseif ($batch->sum('count') < $items->sum('count')) { // 走零星上架
//                    $this->infoAndLog("{$commodity['SKU']} - {$commodity['barCode']} 少上架了, 需求 {$items->sum('count')}，实际上架 {$batch->sum('count')}");
//                    $diff = $items->sum('count') - $batch->sum('count');
//                    $remark = "$entry->entryId 上架数量修正，应上架:{$items->sum('count')}，实际上架:{$batch->sum('count')},通过零星上架:$diff";
//                    $commodity->addCount($diff, InventoryLog::CHANGE_METHOD_SCATTERED_PUT_AWAY, $entry->warehouse_id, $remark);
//                } elseif ($batch->sum('count') > $items->sum('count')) { //走零星下架
//                    $diff = $batch->sum('count') - $items->sum('count');
//                    $remark = "$entry->entryId 上架数量修正，应上架:{$items->sum('count')}，实际上架:{$batch->sum('count')},通过零星下架:$diff";
//                    $commodity->deduceCount(
//                        $diff,
//                        InventoryLog::CHANGE_METHOD_SCATTERED_PUT_AWAY,
//                        $entry->warehouse_id,
//                        $remark
//                    );
//                    $this->infoAndLog("{$commodity['SKU']} - {$commodity['barCode']} 多上架, 需求 {$items->sum('count')}，实际上架 {$batch->sum('count')}");
//                } else { //数量一致，不做处理
//                    $this->infoAndLog("{$commodity['SKU']} - {$commodity['barCode']} 数量一致，无需处理");
//                }
//
//                // 把 item 的 real_count 修正为 count，这样统计头程的实到数，才正确
//                $items->each(function ($boxItem) {
//                    $this->infoAndLog("修正 boxItem{$boxItem->id}的real_count，应当与 count 一致，当前数量：{$boxItem->real_count}，修正为：{$boxItem->count}");
//                    $boxItem->real_count = $boxItem->count;
//                    $boxItem->save();
//                });
//            });
//        });
//        Redis::sadd('full-putaway-warehouse-entry', $entryId);
//    }
}
