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
        $warehouseId = $request->inputValueEmptyDefault('warehouseId', Commodity::currentWarehouse());
        $type = $request->input('type', null);
        if (!in_array($type, WarehouseStorageTask::putAwayCommoditySource())) {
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

        // 如果小包商品不存在，在此新建
        if (!$commonCommodity) {
            $data = $bulkCommodity->toArray();
            $attributes = BulkCommodity::changeAbleColumns();

            // 筛选能够作为转化参数的数据
            $data = array_filter($data, function ($v, $key) use ($attributes) {
                return in_array($key, $attributes);
            }, ARRAY_FILTER_USE_BOTH);

            $commonCommodity = new Commodity($data);
            $commonCommodity->save();
        }

        // 到这里就行，创建一个任务就结束
        // 2. 找一个地方，任务开始执行，给个推荐储位，去查找商品，如果能找到商品，那么走后续上架的推荐， 如果是新商品，那么走新商品首次上架的推荐，在这一步创建商品
        // 2. 在这里要再次判断库存是否充足。
        $task = WarehouseStorageTask::generate($id, $changeCount, $warehouseId, $id, $type, false);
        MessageHelper::notifyCreateCommodityChangeType(WarehouseStorageTask::getChangeTypeName($type), $bulkCommodity->user_id, $warehouseId);
        return $this->response($task);
    }

    public function addBarcodes(Request $request)
    {
        $commodity = $this->findResourceById($request->input('id'));
        $barcodes = $request->input('barcodes');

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
     * 大宗商品出入库记录
     */
    public function storageRecords(Request $request)
    {
        $multiSkuOrBarCode = $request->input('multiSkuOrBarCode');
        $queryType = $request->input('queryType', '');
        $warehouseId = $request->inputValueEmptyDefault('warehouseId', BulkCommodity::currentWarehouse());
        $exportExcel = $request->input('exportExcel', false);
        $queryDateRange = $request->input('queryDateRange');

        $oldModel = new OldBulkWarehouseInventoryLog();
        // 新表旧表对齐字段
        $fields = Schema::getColumnListing($oldModel->getTable());

        $query = BulkWarehouseInventoryLog::query()
            ->select($fields)
            ->where('warehouse_id', $warehouseId)->where('user_id', \auth()->id());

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

        $query->orderBy('id', 'desc');

        $logs = $query->paginate(request('perPage', 20));

        /** @psalm-suppress UndefinedInterfaceMethod */
        $collect = $logs->getCollection()->filter(function ($log) {
            if ($log->commodity_id) {
                $log['user_id'] = $log->user_id;
                $log['name'] = $log->commodity_name;
                $log['bar_code'] = $log->commodity_barcode;

                $log['count'] = $log->add_quantity > 0 ? $log->add_quantity : $log->deduce_quantity;
            }

            // 将返回的 container 内容替换为 join_container_id
            $log->container = $log->rawContainer() ?? $log->container;
            $log->container_id = $log->rawContainer() ?? $log->container;

            return $log;
        });

        /** @psalm-suppress UndefinedInterfaceMethod */
        $logs->setCollection($collect->values());

        return $this->response($logs);
    }
}
