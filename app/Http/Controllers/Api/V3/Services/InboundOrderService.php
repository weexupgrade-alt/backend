<?php

namespace App\Http\Controllers\Api\V3\Services;

use App\Commodity;
use App\Exceptions\ApiV3Exception;
use App\Exceptions\LogicException;
use App\Helper;
use App\Http\Controllers\Traits\ControllerHelpers;
use App\InboundOrder;
use App\InboundOrderBox;
use App\InboundOrderBoxItem;
use App\InboundOrderStocktake;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class InboundOrderService
{
    use ControllerHelpers;

    protected function getResourceModelName(): string
    {
        return InboundOrder::class;
    }

    protected function getCommodityModelName(): string
    {
        return Commodity::class;
    }

    protected function getWarehouseEntryBoxModelName(): string
    {
        return InboundOrderBox::class;
    }

    protected function getWarehouseEntryBoxItemModelName(): string
    {
        return InboundOrderBoxItem::class;
    }

    /**
     * User: Yan
     * DateTime: 2024/12/8
     * 创建入库单
     * @param $request
     * @throws ApiV3Exception
     */
    public function store($request)
    {
        // 检查boxes里面的每个产品id是否存在
        $commodityModelName = $this->getCommodityModelName();
        foreach ($request['boxes'] as $value) {
            foreach ($value['items'] as $item) {
                /** @var Commodity $commodityModelName */
                $commodityModelName::query()->find($item['id'])
                    ?:
                throw new ApiV3Exception(Helper::trans('inbound-order.store.commodity-not-exist', ['id' => $item['id']]));
            }
        }
        return DB::transaction(function () use ($request) {
            $warehouseEntryModelName = $this->getResourceModelName();
            $request['user_id'] = Auth::user()->id;
            $warehouseEntry = new $warehouseEntryModelName($request);

            $warehouseEntry->save();

            $warehouseEntryBoxModelName = $this->getWarehouseEntryBoxModelName();
            $warehouseEntryBoxItemModelName = $this->getWarehouseEntryBoxItemModelName();

            $itemCount = 0;
            foreach ($request['boxes'] as $value) {
                $box = new $warehouseEntryBoxModelName(['boxId' => $value['boxId']]);
                $box->entry_id = $warehouseEntry->id;
                $box->save();

                foreach ($value['items'] as $item) {
                    $boxItem = new $warehouseEntryBoxItemModelName([
                        'commodity_id' => $item['id'],
                        'count' => $item['count']
                    ]);
                    $itemCount += $item['count'];
                    $box->items()->save($boxItem);
                }

                $warehouseEntry->boxes()->save($box);
            }
            // 保存 item 总数
            $warehouseEntry->item_count = $itemCount;
            $warehouseEntry->save();
            // 返回entryId
            return [
                'entryId' => $warehouseEntry->entryId,
            ];
        });
    }

    /**
     * User: Yan
     * @param $request
     * 入库单列表
     */
    public function index($request)
    {
        $state = $request->input('state');
        $resourcesQuery = $this->dealCommonQueries($request)->with('items');
        if ($state) {
            $resourcesQuery = match ($state) {
                InboundOrder::SHOW_STATE_DELETED => $resourcesQuery->withTrashed()->whereNotNull('deleted_at'),
                InboundOrder::SHOW_STATE_STOCKING => $resourcesQuery->whereIn('state', InboundOrder::ofStockTakeState())
                    ->whereHas('stockTake', function ($query) {
                        $query->whereIn('status', InboundOrderStocktake::getStockingStatus());
                    }),
                'user_shipping' => $resourcesQuery->shipping(),
                InboundOrder::STATE_SHIPPING => $resourcesQuery->where('state', InboundOrder::STATE_SHIPPING)
                    ->whereDoesntHave('stockTake'),
                default => $resourcesQuery->where('state', $state),
            };
        }
        $resourcesQuery = $resourcesQuery->orderBy('created_at', 'desc');
        $pagination = $resourcesQuery->paginate(request('limit', 50));
        // deleted_at not is null 则 state = InboundOrder::SHOW_STATE_DELETED
        $pagination->getCollection()->transform(function ($item) {
            if ($item->deleted_at) {
                $item->state = InboundOrder::SHOW_STATE_DELETED;
            }
            // 在途数量 = item_count（计划数量）- item_mounted_count（已上架数量）
            $item->item_in_transit_count = (int)$item->item_count - (int)$item->item_mounted_count;
            return $item;
        });
        return Helper::simplePaginateResponse($pagination);
    }
    protected function dealBulkQuery($resourcesQuery, $isTransport, $filterZeroBoxEntry)
    {
        if ($isTransport) {
            $resourcesQuery->where('is_transport', $isTransport);
            if ($filterZeroBoxEntry) { // 过滤掉所有箱子都发完的 头程 #1443
                $resourcesQuery->whereHas('boxes', function ($q) {
                    $q->whereDoesntHave('order');
                });
            }
        }
        return $resourcesQuery;
    }

    protected function dealCommonQueries(Request $request)
    {
        $entryId = $request->input('multiEntryIds', null);
        $isTransport = $request->input('isTransport');
        $filterZeroBoxEntry = $request->input('filterZeroBoxEntry', false); // 用来和 isTransport 一起过滤掉没有箱子的入库单
        $isOfficialShipper = $request->input('isOfficialShipper', false);
        $entryType = $request->input('entryType');
        $trackingNumber = $request->input('multiTrackingNumbers');
        $warehouseId = $request->inputValueEmptyDefault('warehouseId', Commodity::currentWarehouse());
        $queryDateRange = $request->input('createdAtDateRange');

        $resourcesQuery = InboundOrder::query()
            ->where('warehouse_id', $warehouseId)
            ->where('user_id', Auth::user()->id)
            ->excludeImporting();// 排除导入中的数据

        $resourcesQuery = $this->dealBulkQuery($resourcesQuery, $isTransport, $filterZeroBoxEntry);

        if ($isOfficialShipper == 'true') {
            $resourcesQuery->where('is_official_shipper', true);
        } elseif ($isOfficialShipper == 'false') {
            $resourcesQuery->where('is_official_shipper', false);
        }

        if ($entryType) {
            $resourcesQuery->where('entry_type', $entryType);
        }

        // 批量查询entryId ASN编码
        if ($entryId) {
            $queryEntryIds = explode(',', $entryId);
            if (count($queryEntryIds) > 1) {
                $resourcesQuery->where(function ($_query) use ($queryEntryIds) {
                    $_query->orWhereIn('entryId', $queryEntryIds);
                });
            } else {
                $qEntryId = array_pop($queryEntryIds);
                $resourcesQuery->where(function ($_query) use ($qEntryId) {
                    $_query->orWhere('entryId', $qEntryId);
                });
            }
        }

        if ($trackingNumber) {
            $queryTrackingNumbers = explode(',', $trackingNumber);
            if (count($queryTrackingNumbers) > 1) {
                $resourcesQuery->where(function ($_query) use ($queryTrackingNumbers) {
                    $_query->orWhereIn('trackingNumber', $queryTrackingNumbers);
                });
            } else {
                $qTrackingNumber = array_pop($queryTrackingNumbers);
                $resourcesQuery->where(function ($_query) use ($qTrackingNumber) {
                    $_query->orWhere('trackingNumber', $qTrackingNumber);
                });
            }
        }

        if ($queryDateRange) {
            list($startDate, $endDate) = explode(' - ', $queryDateRange);
            $from = Carbon::parse($startDate)->startOfDay();
            $to = Carbon::parse($endDate)->endOfDay();
            $resourcesQuery->whereBetween('created_at', [$from, $to]);
        }
        return $resourcesQuery;
    }
    /**
     * User: Yan
     * DateTime: 2024/12/8
     * @param $entryId
     * @return mixed
     * @throws LogicException
     * @throws ApiV3Exception
     */
    public function show($entryId)
    {
        $inboundOrderInfo = InboundOrder::query()->withTrashed()
            ->with([
                'boxes' => function ($q) {
                    $q->doesntHave('order');
                    $q->orderBy('id', 'asc');
                },
                'boxes.items'
            ])
            ->where(['entryId' => $entryId])
            ->first();
        if (!$inboundOrderInfo) {
            throw new ApiV3Exception(Helper::trans('inbound-order.show.not-exist'));
        }
        $inboundOrderInfo->boxes->each(function ($box) {
            $box->items->each->setAppends([
                'declareEnglishName',
                'declareChineseName',
                'SKU',
                'declareValue',
                'weight',
                'barCode',
            ]);
        });
        // deleted_at not is null 则 state = InboundOrder::SHOW_STATE_DELETED
        if ($inboundOrderInfo->deleted_at) {
            $inboundOrderInfo->state = InboundOrder::SHOW_STATE_DELETED;
        }
        // 在途数量 = item_count（计划数量）- item_mounted_count（已上架数量）
        $inboundOrderInfo->item_in_transit_count = (int)$inboundOrderInfo->item_count - (int)$inboundOrderInfo->item_mounted_count;
        return $inboundOrderInfo;
    }

    /**
     * User: Yan
     * DateTime: 2024/12/8
     * @param $entryId
     * @param $request
     * @return mixed
     * @throws LogicException 更新入库单
     * @throws ApiV3Exception
     */
    public function update($entryId, $request): mixed
    {
        $inboundInfo = InboundOrder::query()->where('entryId', $entryId)->first();
        if (!$inboundInfo) {
            throw new ApiV3Exception(Helper::trans('inbound-order.update.order-not-exist'));
        }

        if ($inboundInfo->state != InboundOrder::STATE_DRAFT) {
            throw new ApiV3Exception(Helper::trans('inbound-order.update.not-draft-state'));
        }

        if (
            $inboundInfo->isPlatformOrder() &&
            in_array($inboundInfo->state, [InboundOrder::STATE_DRAFT, InboundOrder::STATE_SHIPPING])
        ) {
            throw new ApiV3Exception(Helper::trans('outbound-orders.change-state.order-sent-to-platform'));
        }
        DB::transaction(function () use ($inboundInfo, $request) {
            $inboundInfo->update($request);
            $inboundInfo->items()->delete();
            $inboundInfo->boxes()->delete();

            $warehouseEntryBoxModelName = $this->getWarehouseEntryBoxModelName();
            $warehouseEntryBoxItemModelName = $this->getWarehouseEntryBoxItemModelName();

            // 记录 item 总数
            $itemCount = 0;
            foreach ($request['boxes'] as $value) {
                $box = new $warehouseEntryBoxModelName(['boxId' => $value['boxId']]);
                $box->entry_id = $inboundInfo->id;
                $box->save();

                foreach ($value['items'] as $item) {
                    $boxItem = new $warehouseEntryBoxItemModelName([
                        'commodity_id' => $item['id'],
                        'count' => $item['count']
                    ]);
                    $itemCount += $item['count'];
                    $box->items()->save($boxItem);
                }

                $inboundInfo->boxes()->save($box);
            }
            $inboundInfo->item_count = $itemCount;
            $inboundInfo->save();
        });
        return $inboundInfo;
    }


    /**
     * User: Yan
     * DateTime: 2024/12/8
     * @param $entryId
     * 删除入库单
     * @return mixed
     * @throws ApiV3Exception
     */
    public function destroy($entryId): mixed
    {
        $inboundInfo = InboundOrder::query()->where('entryId', $entryId)->first();
        if (!$inboundInfo) {
            throw new ApiV3Exception(Helper::trans('inbound-order.destroy.not-exist'));
        }
        if ($inboundInfo->isPlatformOrder()) {
            throw new ApiV3Exception(Helper::trans('outbound-orders.change-state.order-sent-to-platform'));
        }
        $inboundInfo->delete();
        return $inboundInfo;
    }

    /**
     * User: Yan
     * DateTime: 2024/12/9
     * @param string $base64File
     * base64转文件[xlsx,xls]
     * @throws ApiV3Exception
     */
    public function base64toOssUrl(string $base64File, string $fileName)
    {
        $extension = Helper::getBase64Extension($base64File);
        $year = date('Y');
        $month = date('m');
        $fileKey = "{$fileName}/{$year}/{$month}/" . Helper::createUuid() . '.' . $extension;
        $filetype = ['xlsx', 'xls'];
        $type = '';
        if (in_array($extension, $filetype)) {
            $type = 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet';
        }
        if ($type == '') {
            throw new ApiV3Exception(Helper::trans('inbound-order.base64to-oss-url.unsupported-file-type'));
        }
        return Helper::uploadOss($base64File, $fileKey, $type, true);
    }
}
