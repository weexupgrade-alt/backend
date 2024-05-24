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
use App\Models\WarehouseStorageTask;
use App\OldBulkWarehouseInventoryLog;
use App\Services\ExcelWriter\BulkCommodityStorageRecordsWriter;
use App\Services\Inventory\StorageManager\StorageManager;
use App\User;
use App\UserBill;
use App\Warehouse;
use Auth;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;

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
        Validator::make(
            $request->all(),
            [
                'count' => [
                    'required',
                    'numeric',
                    'min:1',
                    'max:100000'
                ],
            ],
            [
                'count.required' => '转移数量必须填写',
                'count.numeric' => '转移数量格式错误，请重新检查',
                'count.min' => '最少转移一个商品',
                'count.max' => '商品最多不能超过10万个',
            ]
        )->validate();

        $changeCount = $request->input('count');
        $warehouseId = $request->input('warehouseId', Commodity::currentWarehouse());
        $type = $request->input('type', null);
        if (!in_array($type, WarehouseStorageTask::putAwaySource())) {
            return $this->response([], '请传入转换类型', 400);
        }

        $bulkCommodity = $this->findResourceById($id);

        if (!$changeCount) {
            return $this->response([], '转换失败, 转换数量必须大于0. ', 400);
        }

        $commodityTotalCount = $bulkCommodity->availableCount($warehouseId);
        if ($changeCount > $commodityTotalCount) {
            throw new LogicException("非转运储位中未锁定库存数量不足（{$commodityTotalCount}），转换失败", 422);
        }

        // 如果同样的 SKU有商品，那么看下现有小包商品的归属是否正确
        $commonCommodity = Commodity::where('SKU', $bulkCommodity->SKU)->first();

        if ($commonCommodity && $commonCommodity->user_id != \auth()->id()) {
            throw new LogicException("SKU is exists, please choose new one.");
        }

        // 到这里就行，创建一个任务就结束
        // 2. 找一个地方，任务开始执行，给个推荐储位，去查找商品，如果能找到商品，那么走后续上架的推荐， 如果是新商品，那么走新商品首次上架的推荐，在这一步创建商品
        // 2. 在这里要再次判断库存是否充足。
        $task = WarehouseStorageTask::generate($id, $changeCount, $warehouseId, $id, $type, false);
        MessageHelper::notifyCreateCommodityChangeType(WarehouseStorageTask::getChangeTypeName($type), $bulkCommodity->user_id, $warehouseId);
        return $this->response($task);

        // 开始上架， 拿到任务id，可以获取商品数量，根据接口获取参数，还是上架的那套参数，走上架逻辑，

//        DB::transaction(function () use ($bulkCommodity, $changeCount, $warehouseId) {
//
//
//            $data = $bulkCommodity->toArray();
//            $attributes = BulkCommodity::changeAbleColumns();
//
//            // 筛选能够作为转化参数的数据
//            $data = array_filter($data, function ($v, $key) use ($attributes) {
//                return in_array($key, $attributes);
//            }, ARRAY_FILTER_USE_BOTH);
//
//            if (!$commonCommodity) {
//                $commonCommodity = new Commodity($data);
//                $commonCommodity->save();
//            }
//
//            try {
//                $bulkCommodity->toCommodity($changeCount, $warehouseId, $commonCommodity);
//            } catch (UserStatementException | \Exception $exception) {
//                throw new LogicException($exception->getMessage());
//            }
//        });

//        return $this->response();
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
     * @apiQuery {string}   [multiSkuOrBarCode]    条码:多个用英文逗号分隔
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
        $multiSkuOrBarCode = $request->input('multiSkuOrBarCode');
        $queryType = $request->input('queryType', '');
        $warehouseId = $request->input('warehouseId', BulkCommodity::currentWarehouse());
        $exportExcel = $request->input('exportExcel', false);
        $queryDateRange = $request->input('queryDateRange');

        if (empty($warehouseId)) {
            $warehouseId = BulkCommodity::currentWarehouse();
        }

        $oldModel = new OldBulkWarehouseInventoryLog();
        // 新表旧表对齐字段
        $fields = Schema::getColumnListing($oldModel->getTable());

        $query = BulkWarehouseInventoryLog::query()->select($fields)->whereIn('event', [
            InventoryLog::EVENT_BULK_COMMODITY_STORAGE_CHANGE, InventoryLog::EVENT_BULK_SCATTERED_CHANGE
        ])->where('warehouse_id', $warehouseId)->where('user_id', \auth()->id());
        $oldQuery = OldBulkWarehouseInventoryLog::query()->select($fields)->whereIn('event', [
            InventoryLog::EVENT_BULK_COMMODITY_STORAGE_CHANGE, InventoryLog::EVENT_BULK_SCATTERED_CHANGE
        ])->where('warehouse_id', $warehouseId)->where('user_id', \auth()->id())
            ->where('created_at', '<', '2024-01-01 00:00:00');

        // 此变量标识是否连表查询，如果有查询条件那么就连表查询
        $isUnionAll = false;
        if ($multiSkuOrBarCode) {
            $multiSkuOrBarCode = explode(',', $multiSkuOrBarCode);
            $commodityQuery = BulkCommodity::query();
            if (count($multiSkuOrBarCode) > 1) {
                $commodityQuery->whereIn('barCode', $multiSkuOrBarCode)
                                ->orWhereIn('SKU', $multiSkuOrBarCode);
            } else {
                $multiSkuOrBarCode = array_pop($multiSkuOrBarCode);
                $commodityQuery->where('barCode', 'like', '%' . $multiSkuOrBarCode . '%')
                                ->orWhere('SKU', 'like', '%' . $multiSkuOrBarCode . '%');
            }
            $commodityIds = $commodityQuery->pluck('id')->toArray();
            $query->whereIn('commodity_id', $commodityIds);
            $oldQuery->whereIn('commodity_id', $commodityIds);
            $isUnionAll = true;
        }

        if ($queryType) {
            if (in_array($queryType, array_column(BulkOutboundOrder::types(), 'type'))) {
                $query->where('order_type', $queryType);
                $oldQuery->where('order_type', $queryType);
            } else {
                $query->where('change_method', $queryType);
                $oldQuery->where('change_method', $queryType);
            }
            $isUnionAll = true;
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
            $oldQuery->whereBetween('created_at', [$from, $to]);
            $isUnionAll = true;
        }

        if ($exportExcel) {
            if (!$queryDateRange) {
                $to = \now()->endOfDay();
                $from = $to->copy()->addMonths(-3)->startOfDay();
                $query->whereBetween('created_at', [$from, $to]);
                $oldQuery->whereBetween('created_at', [$from, $to]);
                $queryDateRange = $from->format('Y-m-d') . '-' . $to->format('Y-m-d');
            }
            $query->select(BulkCommodityStorageRecordsWriter::selectFields());
            $oldQuery->select(BulkCommodityStorageRecordsWriter::selectFields());

            /** @psalm-suppress InvalidArgument */
            $newLogsQuery = $query->unionAll($oldQuery);
            // 临时进行数据合并，这里要导出了
            // 合并两张表的查询
//            if ($isUnionAll) {
//                /** @psalm-suppress InvalidArgument */
//                $newLogsQuery = $query->unionAll($oldQuery);
//            } else {
//                $newLogsQuery = $query;
//            }
            $records = $newLogsQuery->get();
            return (new BulkCommodityStorageRecordsWriter($records, \auth()->id() . '-' . $warehouseId . '-' . $queryDateRange . '-大宗商品出入库记录.csv'))->download();
        }

        $query->orderBy('id', 'desc');
        $oldQuery->orderBy('id', 'desc');
        /** @psalm-suppress InvalidArgument */
        $newLogsQuery = $query->unionAll($oldQuery);
        // 合并两张表的查询
//        if ($isUnionAll) {
//            /** @psalm-suppress InvalidArgument */
//            $newLogsQuery = $query->unionAll($oldQuery);
//        } else {
//            $newLogsQuery = $query;
//        }

        $logs = $newLogsQuery->paginate(request('perPage', 20));

        // TODO 20200910 中英文临时处理
        $isChinese = \App::getLocale() == 'zh_CN';

        /** @psalm-suppress UndefinedInterfaceMethod */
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

            // 将返回的 container 内容替换为 join_container_id
            $log->container = $log->rawContainer() ?? $log->container;

            return $log;
        });

        /** @psalm-suppress UndefinedInterfaceMethod */
        $logs->setCollection($collect->values());

        return $this->response($logs);
    }
}
