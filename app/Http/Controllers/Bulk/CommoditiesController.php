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
            Helper::flashMessage('转换失败, 转换数量必须大于0. ', 'danger');
            return back();
        }

        $commodityTotalCount = $bulkCommodity->storageCountByWarehouseId($warehouseId);
        if ($changeCount > $commodityTotalCount) {
            Helper::flashMessage('转换失败 数量不足 库存数量为' . $commodityTotalCount, 'danger');
            return back();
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

        Helper::flashMessage('转换成功');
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

        return response()->json();
    }

    public function storageRecords(Request $request)
    {
        $queryCommodityName = $request->input('queryCommodityName');
        $queryType = $request->input('queryType', '');
        $warehouseId = $request->input('warehouseId', BulkCommodity::currentWarehouse());

        $query = ModelLog::where('event', 'bulk-commodity-storage-change')
            ->where('warehouse_id', $warehouseId);

        if ($queryCommodityName) {
            $commodity = BulkCommodity::where('barCode', $queryCommodityName)->first();
            if ($commodity) {
                $query->whereRaw("meta::json->>'commodity_id'=?", $commodity->id);
            }
        }

        $logs = $query->orderBy('id', 'desc')->get();

        foreach ($logs as $key => $log) {
            //获取商品信息
            $commodity = BulkCommodity::withTrashed()->where('user_id', \Auth::user()->id)->find($log->meta['commodity_id']);

            if (isset($commodity->barCode)) {
                $logs[$key]['name'] = $commodity->declareChineseName;
                $logs[$key]['bar_code'] = $commodity->barCode;

                if (isset($log->meta['entry_id'])) {
                    $logs[$key]['type'] = '头程入库';
                    $logs[$key]['count'] = $log->meta['after_count'] - $log->meta['before_count'];
                } elseif (isset($log->meta['order_id'])) {
                    $order = BulkOutboundOrder::where('orderId', $log->meta['order_id'])->first();
                    $logs[$key]['type'] = empty($order) ? "" : $order->type;
                    $logs[$key]['count'] = $log->meta['before_count'] - $log->meta['after_count'];
                } elseif (isset($log->meta['change-type']) && $log->meta['change-type'] == 'discard') {
                    $logs[$key]['type'] = '弃置';
                    $logs[$key]['count'] = $log->meta['before_count'] - $log->meta['after_count'];
                } elseif ($log->meta['before_count'] > $log->meta['after_count']) {
                    $logs[$key]['type'] = '大转小';
                    $logs[$key]['count'] = $log->meta['before_count'] - $log->meta['after_count'];
                } else {
                    $logs[$key]['type'] = '退仓入库';
                    $logs[$key]['count'] = $log->meta['after_count'] - $log->meta['before_count'];
                }
            } else {
                unset($logs[$key]);
            }
        }

        if ($queryType) {
            $logs = $logs->filter(function ($log) use ($queryType) {
                return $log['type'] == $queryType;
            });
        }

        return view('home.commodities.storage_records', compact(
            'logs',
            'queryCommodityName',
            'queryType',
            'warehouseId'
        ));
    }

    public function discard(Request $request, $id)
    {
        $commodity = BulkCommodity::find($id);
        $count = $request->get('count', 0);
        $warehouseId = $request->input('warehouseId', BulkCommodity::currentWarehouse());

        if ($count > $commodity->storageCountByWarehouseId($warehouseId)) {
            Helper::flashMessage('商品库存不足', 'danger');
            return back();
        }

        DB::transaction(function () use ($commodity, $warehouseId, $count) {
            try {
                $commodity->transferCount = $count;

                $chargeManager = $commodity->getChargeManager();
                $chargeManager->doCharge();
            } catch (UserStatementException $exception) {
                Helper::flashMessage($exception->getMessage(), 'danger');
                return back();
            }

            try {
                $commodity->deduceStorage($count, $warehouseId, ['change-type' => 'discard']);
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
                Helper::flashMessage($exception->getMessage(), 'danger');
                return back();
            }

            MessageHelper::notifyUserDiscardRequest(\Auth::user()->id, $commodity->barCode, $count);
            Helper::flashMessage('弃置成功');
        });
    }
}
