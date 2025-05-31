<?php

namespace App\Services\Business\Inventory\StockTakeManager;

use App\AdminUser;
use App\Commodity;
use App\Exceptions\LogicException;
use App\Helper;
use App\InboundOrder;
use App\InboundOrderStocktakeItem;
use App\ReturnPlanEntry;
use App\ReturnPlanEntryBox;
use App\ReturnPlanEntryError;

/**
 * 退仓计划清点
 */
class ReturnPlanStockTakeManager extends StockTakeManager
{
    /** @var InboundOrder $entry */
    public $entry = null;

    public $box = null;

    public function validateData(): void
    {
        parent::validateData();
    }

    /*
     * 获得头程，如果没有
     */
    public function getEntry()
    {
        $entryBox = ReturnPlanEntryBox::where('trackingNumber', $this->tracking)
            ->first();
        Helper::writeLog('return-plan-stock-take', 'tracking：' . $this->tracking . '获取退仓头程，箱子数据:' . json_encode($entryBox));
        if ($entryBox) { // 用户自建计划
            $this->entry = $entryBox->entry;
            $this->box = $entryBox;
        } else {
            // 用户未自建计划，则需要先创建计划, 和箱子
            /** @var Commodity $commodity */
            $commodity = Commodity::find($this->commodities[0]['id']);
            $warehouseId = Commodity::currentWarehouse();
            $entryAttributes = [
                'user_id' => $commodity->user_id,
                'boxes_count' => 1,
                'warehouse_id' => $warehouseId,
                'state' => ReturnPlanEntry::STATE_CONFIRMED,
            ];
            Helper::writeLog('return-plan-stock-take', 'tracking：' . $this->tracking . '用户未自建计划:' . json_encode($entryAttributes) . '准备创建');
            $entry = new ReturnPlanEntry($entryAttributes);
            $entry->save();
            // 退仓单创建完成之后，进行一下确认
            $entry->runEvent('confirm');

            $boxAttributes = [
                'boxId' => 1,
                'trackingNumber' => $this->tracking,
            ];
            Helper::writeLog('return-plan-stock-take', 'tracking：' . $this->tracking . '用户未自建计划-创建箱子:' . json_encode($boxAttributes) . '准备创建');
            ReturnPlanEntry::build($entry, $boxAttributes, $this->commodities);

            $this->entry = $entry;
            $this->box = $entry->boxes->first();
        }

        $this->sourceId = $this->entry->id;
        return $this->entry;
    }

    public function stockTakeBefore()
    {
        $entry = $this->getEntry();
        // 查看清点单状态是否支持清点
        if (!$entry->canCheck()) {
            throw new LogicException(Helper::trans('return-plan-stock-take.validate-data.state-not-supported', [
                'state' => $entry->state
            ]));
        }

        // 处理清点前， 查看当前箱子是否已经被清点过了
        $entryBox = ReturnPlanEntryBox::where('trackingNumber', $this->tracking)
            ->first();

        if ($entryBox) { // 用户自建计划
            $this->entry = $entryBox->entry;
            if ($entryBox->state != ReturnPlanEntryBox::STATE_WAIT) {
                throw new LogicException(Helper::trans('return-plan-stock-take.stock-take-before.box-already-checked'));
            }
            $this->box = $entryBox;
        }
    }

    public function stockTakeAfter()
    {
        // 查看是否有卡车 和 优先入库的参数
        $isSave = false;
        // 拿取退仓计划和箱子
        $entry = $this->getEntry();
        $box = ReturnPlanEntryBox::where('trackingNumber', $this->tracking)
            ->first();

        // 优先入库费
        if (!is_null($this->params['is_inbound_first'])) {
            $entry->is_inbound_first = $this->params['is_inbound_first'];
            $box->is_inbound_first = $this->params['is_inbound_first'];
            $box->save();
        }

        // 是否卡车
        if (!is_null($this->params['is_truck'])) {
            $entry->is_truck = $this->params['is_truck'];
            $isSave = true;
        }

        if ($isSave) {
            $entry->save();
        }
    }

    /**
     * 后续明细保存数据
     */
    public function stockTakeSave()
    {
        // 拿取退仓计划和箱子
        $entry = $this->getEntry();
        $box = $this->box;

        parent::stockTakeSave();

        // 记录状态未已清点
        $box->state = ReturnPlanEntryBox::STATE_STOCKTAKE;
        $box->save();

        /** @var AdminUser $user */
        $user = auth('admin')->user();

        // 保存清点明细
        foreach ($this->commodities as $commodity) {
            if (!$box->items()->where('commodity_id', $commodity)->exists()) {
                $bulk = Commodity::find($commodity['id']);
                throw new LogicException(Helper::trans('return-plan-stock-take.stock-take-save.commodity-not-in-plan', [
                    'barcode' => $bulk['barCode']
                ]));
            }
            $modelItem = new InboundOrderStocktakeItem();
            $modelItem->stocktake_id = $this->stockTake->id;
            $modelItem->commodity_id = $commodity['id'];
            $modelItem->warehouse_id = $entry->warehouse_id;
            $modelItem->count = $commodity['count'];
            $modelItem->unqualified_count = $commodity['unqualified_count'] ?? 0;
            $modelItem->put_item_count = 0;
            $modelItem->entry_max_count = $entry->total_items_count;
            $modelItem->user_id = $user->id;
            // note:保存 退仓箱子的 id 字段
            $modelItem->box_id = $box->id;
            $modelItem->save();
        }

        // 异常货物记录
        if (request()->unExistBarcodes) {
            ReturnPlanEntryError::build(request()->unExistBarcodes, $this->entry->user_id, $this->tracking, $this->entry->warehouse_id);
        }

        return $this->stockTake;
    }
}
