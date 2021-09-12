<?php

namespace App\Http\Controllers\Bulk;

use App\BulkCommodity;
use App\BulkCommodityDiscardRecord;
use App\BulkOutboundOrder;
use App\BulkWarehouseStorage;
use App\Commodity;
use App\Exceptions\LogicException;
use App\Exceptions\UserStatementException;
use App\Exceptions\InventoryException;
use App\Helper;
use App\InventoryLog;
use App\MessageHelper;
use App\ModelLog;
use App\UserBill;
use Auth;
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

    protected function confirmedClause()
    {
        return Auth::user()->confirmed_bulk_clause;
    }

    protected function userConfirmClause()
    {
        $user = Auth::user();
        $user->confirmed_bulk_clause = true;
        $user->save();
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

        $commodityTotalCount = $bulkCommodity->storageCountByWarehouseId($warehouseId);
        if ($changeCount > $commodityTotalCount) {
            return $this->response([], '转换失败 数量不足 库存数量为' . $commodityTotalCount, 400);
        }

        \DB::transaction(function () use ($bulkCommodity, $changeCount, $warehouseId) {
            $commonCommodity = Commodity::query()
                ->where('SKU', $bulkCommodity->SKU)
                ->where('user_id', \Auth::user()->id)
                ->first();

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
            } catch (UserStatementException $exception) {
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

    public function storageRecords(Request $request)
    {
        $queryCommodityName = $request->input('queryCommodityName');
        $queryType = $request->input('queryType', '');
        $warehouseId = $request->input('warehouseId', BulkCommodity::currentWarehouse());

        $query = ModelLog::where('event', InventoryLog::EVENT_BULK_COMMODITY_STORAGE_CHANGE)
            ->where('warehouse_id', $warehouseId);

        if ($queryCommodityName) {
            // $commodity = BulkCommodity::where('barCode', $queryCommodityName)->first();
            // if ($commodity) {
            //     $query->whereRaw("meta::json->>'commodity_id'=?", $commodity->id);
            // }
            $query->where('commodity_barcode', $queryCommodityName);
        }

        if ($queryType) {
            // $collect = $collect->filter(function ($log) use ($queryType) {
            //     return $log['type'] == $queryType;
            // });
            \Log::info('change-type:' . $queryType);
            $query->where('change_method', $queryType);
        }

        $logs = $query->orderBy('id', 'desc')->paginate(request('perPage', 20));

        // TODO 20200910 中英文临时处理
        $isChinese = \App::getLocale() == 'zh_CN';

        $collect = $logs->getCollection()->filter(function ($log) use ($isChinese) {
            if ($log->commodity_id) {
                $log['user_id'] = $log->user_id;
                $log['name'] = $log->commodity_name;
                $log['bar_code'] = $log->commodity_barcode;

                // if (isset($log->meta['entry_id'])) {
                //     $log['type'] = $isChinese ? '头程入库' : 'Inbound Shipment Increase';
                //     $log['count'] = $log->meta['after_count'] ?? $log->after_quantity - $log->meta['before_count'] ?? $log->before_quantity;
                // } elseif (isset($log->meta['order_id'])) {
                //     $order = BulkOutboundOrder::where('orderId', $log->meta['order_id'] ?? $log->order_id)->first();
                //     $log['type'] = empty($order) ? "" : $order->type;
                //     $log['count'] = $log->meta['before_count'] - $log->meta['after_count'];
                // } elseif (isset($log->meta['change-type']) && $log->meta['change-type'] == 'discard') {
                //     $log['type'] = $isChinese ? '弃置' : 'Dispose';
                //     $log['count'] = $log->meta['before_count'] - $log->meta['after_count'];
                // }
                // elseif ($log->meta['before_count'] ?? $log->before_quantity > $log->meta['after_count'] ?? $log->after_quantity) {
                //     $log['type'] = $isChinese ? '大转小' : 'Bulk to Dropshipping';
                //     $log['count'] = $log->meta['before_count'] - $log->meta['after_count'];
                // } else {
                //     $log['type'] = $isChinese ? '退仓入库' : 'Transfer Shipment Increase';
                //     $log['count'] = $log->meta['after_count'] - $log->meta['before_count'];
                // }

                // if (isset($log->meta['change-type']) && $log->meta['change-type'] == 'delete-plan') {
                //     $log['type'] = $isChinese ? '储位清空' : 'Storage Unit Clear';
                //     $log['count'] = $log->meta['count'];
                // }


                $log['count'] = $log->add_quantity > 0 ?  $log->add_quantity : $log->deduce_quantity;
                switch ($log->change_method) {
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
                        $log['type'] =  $isChinese ? '出库' : 'BULK OUTBOUND ORDER';
                        break;
                    case  InventoryLog::CHANGE_METHOD_RETURN_PLAN_ERROR:
                        $log['type'] =  $isChinese ? '换标' : 'BULK COMMODITY CHANGE BARCODE';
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
        $commodity = BulkCommodity::find($id);
        $count = $request->get('count', 0);
        $warehouseId = $request->input('warehouseId', BulkCommodity::currentWarehouse());

        if ($count > $commodity->storageCountByWarehouseId($warehouseId)) {
            return $this->response([], '商品库存不足', 400);
        }

        DB::transaction(function () use ($commodity, $warehouseId, $count) {
            try {
                $commodity->transferCount = $count;

                $chargeManager = $commodity->getChargeManager();
                $chargeManager->setMeta(['warehouse_id' => $warehouseId]);
                $chargeManager->doCharge();
            } catch (UserStatementException $exception) {
                return $this->response([], $exception->getMessage(), 400);
            }

            try {
                $commodity->deduceStorage($count, $warehouseId, ['change-type' => 'discard'], false);

                $warehouseStorageCount = $commodity->warehouseStorageCount($warehouseId);

                $deduceCount = 0;
                if ($warehouseStorageCount > 0) {

                    $deduceCount = $count;
                    if ($deduceCount > $warehouseStorageCount) {
                        $deduceCount = $warehouseStorageCount;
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

            MessageHelper::notifyUserDiscardRequest(\Auth::user()->id, $commodity->barCode, $count);
        });

        return $this->response();
    }
}
