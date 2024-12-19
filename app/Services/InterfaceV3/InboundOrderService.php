<?php

namespace App\Services\InterfaceV3;

use App\Commodity;
use App\Exceptions\LogicException;
use App\Helper;
use App\Http\Controllers\Traits\ControllerHelpers;
use App\InboundOrder;
use App\InboundOrderBox;
use App\InboundOrderBoxItem;
use App\InboundOrderStocktake;
use App\ReturnPlanEntryBox;
use App\ReturnPlanEntryBoxItem;
use App\Services\AsyncTask\AsyncTaskService;
use App\Services\AsyncTask\ExcelWriter\ClientWarehouseEntryExcelWriter;
use App\Services\ExcelWriter\WarehouseEntryWriter;
use App\Services\Notify\Feishu;
use App\Services\SnowflakeService;
use App\Warehouse;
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
     * @param $request
     * //data.is_official_shipper 是否至美通承运
     * //data.entry_type 发货类型
     * //data.trackingNumber 运单号
     * //data.commercial_invoice_url //Commercial Invoice
     * //data.packing_list_url //Packing List
     * //data.customs_file_url //Custom File
     * //data.boxes //箱子数据
     * //data.remark //备注
     * //data.is_transport //是否运输 作用于entry_type确定的
     * 创建入库单
     * @throws LogicException
     */
    public function store($request): void
    {
        // 检查boxes里面的每个产品id是否存在
        $commodityModelName = $this->getCommodityModelName();
        foreach ($request['boxes'] as $value) {
            foreach ($value['items'] as $item) {
                /** @var Commodity $commodityModelName */
                $commodityModelName::find($item['id']) ?: throw new LogicException('商品id:' . $item['id'] . '不存在');
            }
        }
        DB::transaction(function () use ($request) {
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

        $resources = $resourcesQuery->paginate(request('limit', 20));

        foreach ($resources as $info) {
            $inboundOrder = new InboundOrder();
            // 获取上架情况
            $info['put_on_at'] = '';
            $putOnAt = $inboundOrder->getFirstPutOnTime($info->id);
            if ($putOnAt) {
                $info['put_on_at'] = $putOnAt;
            }
        }
        return $resources;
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
        $entryId = $request->input('entryId', null);
        $isTransport = $request->input('isTransport');
        $filterZeroBoxEntry = $request->input('filterZeroBoxEntry', false); // 用来和 isTransport 一起过滤掉没有箱子的入库单
        $isOfficialShipper = $request->input('isOfficialShipper');
        $entryType = $request->input('entryType');
        $trackingNumber = $request->input('trackingNumber');
        $warehouseId = $request->inputValueEmptyDefault('warehouseId', Commodity::currentWarehouse());
        $queryDateRange = $request->input('queryDateRange');

        $resourcesQuery = InboundOrder::query()
            ->where('warehouse_id', $warehouseId)
            ->where('user_id', Auth::user()->id);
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
            throw new LogicException('入库单不存在');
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
        // 获取上架情况
        $inboundOrderInfo['put_on_at'] = '';
        $putOnAt = $inboundOrderInfo->getFirstPutOnTime($inboundOrderInfo->id);
        if ($putOnAt) {
            $inboundOrderInfo['put_on_at'] = $putOnAt;
        }
        return $inboundOrderInfo;
    }

    /**
     * User: Yan
     * DateTime: 2024/12/8
     * @param $entryId
     * @param $request
     * @return mixed
     * @throws LogicException 更新入库单
     */
    public function update($entryId, $request): mixed
    {
        $inboundInfo = InboundOrder::query()->where('entryId', $entryId)->first();
        if (!$inboundInfo) {
            throw new LogicException('订单不存在，请核对');
        }

        if ($inboundInfo->state != InboundOrder::STATE_DRAFT) {
            throw new LogicException('订单非草稿状态，请核对');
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
     * @throws LogicException
     */
    public function destroy($entryId): mixed
    {
        $inboundInfo = InboundOrder::query()->where('entryId', $entryId)->first();
        if (!$inboundInfo) {
            throw new LogicException('入库单不存在');
        }
        $inboundInfo->delete();
        return $inboundInfo;
    }

    /**
     * User: Yan
     * DateTime: 2024/12/9
     * @param string $base64File
     * base64转文件[xlsx,xls]
     * @throws LogicException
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
            throw new LogicException('不支持的文件类型');
        }
        return Helper::uploadOss($base64File, $fileKey, $type, true);
    }
}
