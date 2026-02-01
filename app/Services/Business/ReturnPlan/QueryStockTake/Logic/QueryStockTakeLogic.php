<?php

namespace App\Services\Business\ReturnPlan\QueryStockTake\Logic;

use App\InboundOrderStocktake;
use App\ReturnPlanEntryBox;
use App\Services\Business\ReturnPlan\QueryStockTake\Validator\QueryStockTakeValidate;
use App\Services\Business\ServiceAbstract;

class QueryStockTakeLogic extends ServiceAbstract
{
    public array $rules = [
        QueryStockTakeValidate::class
    ];

    public function run(): array
    {
        $data = $this->data;
        $sourceType = $data['source_type'] ?? null;
        $sourceId = $data['source_id'] ?? null;
        $tracking = $data['tracking'] ?? null;

        if (!empty($tracking)) {
            // tracking 支持多选
            $trackingList = explode(',', $tracking);
            $box = ReturnPlanEntryBox::query()->whereIn('trackingNumber', $trackingList)->get();
            if ($box->count() > 0) {
                $sourceId = implode(',', $box->pluck('entry_id')->unique()->toArray());
            } else {
                // tracking 查询比较特殊，独立于 sourceId 的查询，这里如果查询不到箱子，则返回一个空数据，表明没有清点数据
                return [];
            }
        }

        //source = entries 的，是需要包含 entries ， bulk_entries_transport 和bulk_entries_non_transport 这三种都能查出来
        if (in_array($sourceType, InboundOrderStocktake::getEntrySourceList())) {
            $whereInSource = InboundOrderStocktake::getEntrySourceList();
        } else {
            $whereInSource = [
                $sourceType
            ];
        }
        $query = InboundOrderStocktake::query()
            ->whereIn('source', $whereInSource)
            ->when($sourceId, function ($query) use ($sourceId) {
                $sourceIds = explode(',', $sourceId);
                $query->whereIn('source_id', $sourceIds);
            })
            // ->when($tracking, function ($query) use ($tracking) {
            //     $box = ReturnPlanEntryBox::where('trackingNumber', $tracking)->first();
            //     if (empty($box)) {
            //         return null;
            //     }
            //     $query->where('source_id', $box->entry_id);
            // })
            ->where('is_robot_job', false);

        $orderId = $data['order_id'] ?? null;
        // 如果现在是头程清点，并且orderId 不为空，那么进行一个查询
        if ($sourceType == InboundOrderStocktake::SOURCE_TYPE_WAREHOUSE_ENTRIES && !empty($orderId)) {
            // 分割一下orderId
            $exps = explode('.', $orderId);
            if (count($exps) == 2) {
                $boxId = $exps[1];
                // 做一个 has的属性筛选
                $query->whereHas('items', function ($query) use ($boxId) {
                    $query->where('box_id', $boxId);
                });
            }
        }

        $with = [
            'items.commodity',
            'boxes.box.items.commodity',
            'items.bulkCommodity',
        ];

        if ($sourceType == InboundOrderStocktake::SOURCE_TYPE_RETURN_PLAN) {
            $with[] = 'items.returnBox';
        }

        $results = $query
            ->orderBy('status', 'desc')
            ->with($with)->get();

        if ($sourceType == InboundOrderStocktake::SOURCE_TYPE_RETURN_PLAN) {
            $results = $results->map(function ($result) {
                // 假设 items 是一个集合，并且你只需要第一个 item 的 returnBox 的 trackingNumber
                if ($result->items->isNotEmpty()) {
                    $firstItem = $result->items->first();
                    if ($firstItem->returnBox) {
                        $result->trackingNumber = $firstItem->returnBox->trackingNumber;
                    }
                }
                return $result;
            });
        }

        return $results->toArray();
    }
}
