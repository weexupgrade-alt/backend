<?php

namespace App\Http\Controllers\Bulk;

use App\BulkCommodity;
use App\BulkCommodityDiscardRecord;
use App\BulkOutboundOrder;
use App\BulkWarehouseInventoryLog;
use App\BulkWarehouseStorage;
use App\Commodity;
use App\Exceptions\LogicException;
use App\Exceptions\UserStatementException;
use App\Exceptions\InventoryException;
use App\Helper;
use App\InventoryLog;
use App\MessageHelper;
use App\ModelLog;
use App\Services\ExcelWriter\BulkCommodityStorageRecordsWriter;
use App\UserBill;
use App\Warehouse;
use Auth;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class CommoditiesController extends BaseController
{
    use \App\Http\Controllers\Traits\CommoditiesController;

    protected function getResourceModelName()
    {
        return BulkCommodity::class;
    }

    protected function routeNameSpace()
    {
        return 'bulk.commodities';
    }

    // 大转小
    public function changeType($id, Request $request)
    {
        $changeCount = $request->input('count');
        $warehouseId = $request->input('warehouseId', Commodity::currentWarehouse());

        $bulkCommodity = $this->findResourceById($id);

        if (!$changeCount) {
            return $this->response([], '转换失败, 转换数量必须大于0. ', 400);
        }

        $commodityTotalCount = $bulkCommodity->availableCount($warehouseId);
        if ($changeCount > $commodityTotalCount) {
            return $this->response([], '转换失败 数量不足(只能从非转运储位,且未锁定部分扣减库存)，库存数量为' . $commodityTotalCount, 400);
        }

        DB::transaction(function () use ($bulkCommodity, $changeCount, $warehouseId) {
            $commonCommodity = Commodity::where('SKU', $bulkCommodity->SKU)->first();

            if ($commonCommodity && $commonCommodity->user_id != \auth()->id()) {
                throw new LogicException("SKU is exists, please choose new one.");
            }

            $data = $bulkCommodity->toArray();
            $attributes = BulkCommodity::changeAbleColumns();

            // 筛选能够作为转化参数的数据
            $data = array_filter($data, function ($v, $key) use ($attributes) {
                return in_array($key, $attributes);
            }, ARRAY_FILTER_USE_BOTH);

            if (!$commonCommodity) {
                $commonCommodity = new Commodity($data);
                $commonCommodity->save();
            }

            try {
                $bulkCommodity->toCommodity($changeCount, $warehouseId, $commonCommodity);
            } catch (UserStatementException | \Exception $exception) {
                throw new LogicException($exception->getMessage());
            }
        });

        return $this->response();
    }

    public function addBarcodes(Request $request)
    {
        $commodity = $this->findResourceById($request->input('id'));
        $barcodes  = $request->input('barcodes');

        $barcodes = explode("\n", $barcodes);

        $data = $commodity->toArray();

        $attributes = BulkCommodity::changeAbleColumns();

        // 筛选能够作为转化参数的数据
        $data = array_filter($data, function ($v, $key) use ($attributes) {
            return in_array($key, $attributes);
        }, ARRAY_FILTER_USE_BOTH);

        foreach ($barcodes as $barcode) {
            $data['barCode'] = trim($barcode);
            $newCommodity = new BulkCommodity($data);
            $newCommodity->save();
        }

        return $this->response();
    }

    /**
     *
     * @apiGroup 大宗商品管理
     * @apiName 大宗商品出入库记录
     * @api {get} /bulk-service/commodities/storage/records 大宗商品出入库记录
     *
     * @apiVersion 1.0.0
     *
     * @apiHeader {string} Authorization Bearer Token
     *
     * @apiQuery {integer}  [warehouseId]           仓库ID
     * @apiQuery {string}   [queryCommodityName]    条码
     * @apiQuery {string}   [queryType]             类型
     * @apiQuery {string}   [queryDateRange]        时间范围：`2023-02-01 - 2023-02-28`
     * @apiQuery {string}   [exportExcel]           是否导出 excel
     * @apiQuery {integer}  [perPage=20]            每页数量
     * @apiQuery {integer}  [page]                  页数
     *
     * @apiSuccessExample {json} Success-Response:
     * {
     *     "data": {
     *         "current_page": 1,
     *         "data": [
     *              {
     *                  "id": 660932,
     *                  "logable_id": "91259",
     *                  "logable_type": "App\\BulkCommodity",
     *                  "event": "bulk-commodity-storage-change",
     *                  "meta": {
     *                      "entry_id": 6604,
     *                      "entry_no": "BA821242108310001",
     *                      "container": [
     *                          "AR13"
     *                      ],
     *                      "after_count": 48,
     *                      "before_count": 40,
     *                      "commodity_id": 91259,
     *                      "container_id": [
     *                          2826
     *                      ]
     *                  },
     *                  "created_at": "2021-10-18T18:52:51.000000Z",
     *                  "updated_at": "2021-10-18T18:52:51.000000Z",
     *                  "warehouse_id": 2,
     *                  "change_method": "bulk-warehouse-entry",
     *                  "add_quantity": 8,
     *                  "deduce_quantity": 0,
     *                  "before_quantity": 40,
     *                  "after_quantity": 48,
     *                  "commodity_id": 91259,
     *                  "commodity_name": "水龙头",
     *                  "commodity_barcode": "X002ATTMC7",
     *                  "container_id": "2826",
     *                  "container": "AR13",
     *                  "order_id": null,
     *                  "order_no": null,
     *                  "entry_id": 6604,
     *                  "entry_no": "BA821242108310001",
     *                  "user_id": 82124,
     *                  "order_type": null,
     *                  "name": "水龙头",
     *                  "bar_code": "X002ATTMC7",
     *                  "count": 8,
     *                  "type": "头程入库"
     *              }
     *         ],
     *         "first_page_url": "http://localhost:8888/bulk-service/commodities/storage/records?page=1",
     *         "from": null,
     *         "last_page": 1,
     *         "last_page_url": "http://localhost:8888/bulk-service/commodities/storage/records?page=1",
     *         "links": [
     *             {
     *                 "url": null,
     *                 "label": "&laquo; Previous",
     *                 "active": false
     *             },
     *             {
     *                 "url": "http://localhost:8888/bulk-service/commodities/storage/records?page=1",
     *                 "label": "1",
     *                 "active": true
     *             },
     *             {
     *                 "url": null,
     *                 "label": "Next &raquo;",
     *                 "active": false
     *             }
     *         ],
     *         "next_page_url": null,
     *         "path": "http://localhost:8888/bulk-service/commodities/storage/records",
     *         "per_page": 20,
     *         "prev_page_url": null,
     *         "to": null,
     *         "total": 0
     *     },
     *     "meta": [],
     *     "message": "操作成功",
     *     "code": 200
     * }
     */
    public function storageRecords(Request $request)
    {
        $queryCommodityName = $request->input('queryCommodityName');
        $queryType = $request->input('queryType', '');
        $warehouseId = $request->input('warehouseId', BulkCommodity::currentWarehouse());
        $exportExcel = $request->input('exportExcel', false);
        $queryDateRange = $request->input('queryDateRange');

        $query = BulkWarehouseInventoryLog::whereIn('event', [
            InventoryLog::EVENT_BULK_COMMODITY_STORAGE_CHANGE,InventoryLog::EVENT_BULK_SCATTERED_CHANGE
        ])->where('warehouse_id', $warehouseId)->where('user_id', \auth()->id());

        if ($queryCommodityName) {
            $query->where('commodity_barcode', $queryCommodityName);
        }

        if ($queryType) {
            if (in_array($queryType, array_column(BulkOutboundOrder::types(), 'type'))) {
                $query->where('order_type', $queryType);
            } else {
                $query->where('change_method', $queryType);
            }
        }

        if ($queryDateRange) {
            [$startDate, $endDate] = explode(' - ', $queryDateRange);
            $from = Carbon::parse($startDate)->startOfDay();
            $to = Carbon::parse($endDate)->endOfDay();
            // 导出时限制查询范围不能超过三个月
            if ($exportExcel && $from->copy()->endOfDay()->floatDiffInMonths($to) > 3) {
                throw new LogicException('导出时间范围不能超过三个月');
            }
            $query->whereBetween('created_at', [$from, $to]);
        }

        if ($exportExcel) {
            if (!$queryDateRange) {
                $to = \now()->endOfDay();
                $from = $to->copy()->addMonths(-3)->startOfDay();
                $query->whereBetween('created_at', [$from, $to]);
                $queryDateRange = $from->format('Y-m-d') . '-' . $to->format('Y-m-d');
            }
            $query->select(BulkCommodityStorageRecordsWriter::selectFields());
            $records = $query->get();
            return (new BulkCommodityStorageRecordsWriter($records, \auth()->id() . '-' . $warehouseId . '-' . $queryDateRange . '-大宗商品出入库记录.csv'))->download();
        }

        $logs = $query->orderBy('id', 'desc')->paginate(request('perPage', 20));

        // TODO 20200910 中英文临时处理
        $isChinese = \App::getLocale() == 'zh_CN';

        $collect = $logs->getCollection()->filter(function ($log) use ($isChinese) {
            if ($log->commodity_id) {
                $log['user_id'] = $log->user_id;
                $log['name'] = $log->commodity_name;
                $log['bar_code'] = $log->commodity_barcode;

                $log['count'] = $log->add_quantity > 0 ? $log->add_quantity : $log->deduce_quantity;
                switch ($log->change_method) {
                    case InventoryLog::CHANGE_METHOD_SCATTERED_PUT_AWAY:
                        $name = $log['add_quantity'] > 0 ? '零星上架' : '零星下架';
                        $log['type'] =  $isChinese ? $name : 'BULK SCATTER PUTAWAY';
                        break;
                    case InventoryLog::CHANGE_METHOD_TO_BULK_COMMODITY:
                        $log['type'] =  $isChinese ? '小转大' : 'CHANGE TO BULK COMMODITY';
                        break;
                    case InventoryLog::CHANGE_METHOD_TO_COMMON_COMMODITY:
                        $log['type'] =  $isChinese ? '大转小' : 'CHANGE TO COMMON COMMODITY';
                        break;
                    case InventoryLog::CHANGE_METHOD_BULK_WARE_HOUSE_ENTRY:
                        $log['type'] =  $isChinese ? '头程入库' : 'BULK WAREHOUSE ENTRY';
                        break;
                    case InventoryLog::CHANGE_METHOD_RETURN_PLAN_ENTRY:
                        $log['type'] =  $isChinese ? '退仓入库' : 'RETURN PLAN ENTRY';
                        break;
                    case InventoryLog::CHANGE_METHOD_RETURN_PLAN_DELETE:
                        $log['type'] =  $isChinese ? '退仓计划删除' : 'RETURN PLAN DELETE';
                        break;
                    case InventoryLog::CHANGE_METHOD_BULK_COMMODITY_DISCARD:
                        $log['type'] =  $isChinese ? '弃置' : 'BULK COMMODITY DISCARD';
                        break;
                    case InventoryLog::CHANGE_METHOD_BULK_OUTBOUND_ORDER:
                        $log['type'] =  $isChinese ? '出库' : 'BULK OUTBOUND ORDER' . "({$log->order_type})";
                        $log['type'] .=  '(' . $log->order_type . ')';
                        break;
                    case InventoryLog::CHANGE_METHOD_RETURN_PLAN_ERROR:
                        $log['type'] =  $isChinese ? '换标' : 'BULK COMMODITY CHANGE BARCODE';
                        break;
                    case InventoryLog::CHANGE_METHOD_BULK_RETURN_ERROR_MATCHED:
                        $log['type'] =  $isChinese ? '异常货物认领' : 'ERROR COMMODITY MATCHED';
                        break;
                    default:
                        $log['type'] = $log->change_method;
                }
            }
            return $log;
        });



        $logs->setCollection($collect->values());

        return $this->response($logs);
    }

    public function discard(Request $request, $id)
    {
        /** @var BulkCommodity $commodity */
        $commodity = BulkCommodity::find($id);
        $count = $request->get('count', 0);
        $warehouseId = $request->input('warehouseId', BulkCommodity::currentWarehouse());

        // 只能从非转运储位中扣减
        $warehouseMountedCount = $commodity->warehouseNotTransportMountedCountRealTime($warehouseId);

        Helper::writeLog('debug', 'DISCARD start: comId=' . $id . '| count=' . $count . '| wId=' . $warehouseId . '| warehouseMountedCount=' . $warehouseMountedCount);
        if ($count > $warehouseMountedCount) {
            return $this->response([], '商品库存不足(只能从非转运储位,且未锁定部分扣减库存)', 400);
        }

        DB::transaction(function () use ($commodity, $warehouseId, $count, $warehouseMountedCount) {
            $commodity->transferCount = $count;

            try {
                $deduceCount = 0;
                if ($warehouseMountedCount > 0) {
                    $deduceCount = $count;
                    if ($deduceCount > $warehouseMountedCount) {
                        $deduceCount = $warehouseMountedCount;
                    }

                    BulkCommodity::discard($commodity->id, $warehouseId, $deduceCount);
                }

                if ($count > $deduceCount) {
                    BulkCommodityDiscardRecord::create([
                        'entry_id' => BulkCommodityDiscardRecord::createEntryId($commodity->user_id),
                        'user_id' => $commodity->user_id,
                        'barCode' => $commodity->barCode,
                        'warehouse_id' => $warehouseId,
                        'container' => '',
                        'tracking' => '',
                        'number' => $count - $deduceCount,
                    ]);
                }
            } catch (InventoryException $exception) {
                return $this->response([], $exception->getMessage(), 400);
            }

            try {
                $commodity->currency = Warehouse::getCurrencyForWarehouseId($warehouseId);
                $chargeManager = $commodity->getChargeManager();
                $chargeManager->setMeta(['warehouse_id' => $warehouseId]);
                $chargeManager->doCharge();
            } catch (UserStatementException $exception) {
                return $this->response([], $exception->getMessage(), 400);
            }
        });

        MessageHelper::notifyUserDiscardRequest(\auth()->id(), $commodity->barCode, $count, $warehouseId);

        return $this->response();
    }
}
