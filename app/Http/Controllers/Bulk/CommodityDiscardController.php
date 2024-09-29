<?php

namespace App\Http\Controllers\Bulk;

use App\BulkCommodity;
use App\BulkCommodityDiscard;
use App\Exceptions\LogicException;
use App\Helper;
use App\Services\BackendTask\BTaskBulkCommodityDiscardCancel;
use App\Services\BackendTask\BTaskBulkCommodityDiscardConfirm;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

// 弃用
class CommodityDiscardController extends BaseController
{
    // private function getQueries(Request $request)
    // {
    //     $this->validate($request, [
    //         'state' => 'integer',
    //         'multiSkuOrBarCode' => 'string',
    //     ]);
    //     $multiSkuOrBarCode = $request->input('multiSkuOrBarCode');
    //     $warehouseId = $request->inputValueEmptyDefault('warehouseId', BulkCommodity::currentWarehouse());
    //     $query = BulkCommodityDiscard::with('commodity')->where('warehouse_id', $warehouseId)->where('user_id', Auth::user()->id);

    //     if ($request->has('state')) {
    //         $query->where('state', $request->get('state'));
    //     }
    //     if ($multiSkuOrBarCode) {
    //         $query->whereHas(
    //             'commodity',
    //             function ($q) use ($multiSkuOrBarCode) {
    //                 $querySkus = explode(',', $multiSkuOrBarCode);
    //                 if (count($querySkus) > 1) {
    //                     $q->whereIn('SKU', $querySkus)->orWhereIn('barCode', $querySkus);
    //                 } else {
    //                     $qSku = array_pop($querySkus);
    //                     $q->where('SKU', 'like', '%' . $qSku . '%')->orWhere('barCode', 'like', '%' . $qSku . '%');
    //                 }
    //             }
    //         );
    //     }
    //     return $query;
    // }
    // private function dealBatchQueries(Request $request, $serviceClass)
    // {
    //     $query = null;
    //     if ($request->has('ids')) {
    //         $ids = $request->json('ids');
    //         if (!is_array($ids)) {
    //             throw new LogicException('ids 参数格式不正确');
    //         }
    //         $query = BulkCommodityDiscard::with('commodity')->where('user_id', Auth::user()->id)->whereIn('id', $ids);
    //     }
    //     if ($request->has('state') || $request->has('multiSkuOrBarCode')) {
    //         if ($request->has('state') && $request->get('state') != BulkCommodityDiscard::STATE_DRAFT) {
    //             throw new LogicException('只有草稿状态的弃置订单才能执行批量操作');
    //         }
    //         $query = $this->getQueries($request);
    //     }
    //     if (!$query) {
    //         throw new LogicException('指定的批量操作参数不正确');
    //     }

    //     $totalTargetNum = $query->count();
    //     if ($totalTargetNum > $serviceClass::$maxTargetsNum) {
    //         throw new LogicException('当前可执行的该类订单数目为' . $totalTargetNum . '，数目过大，请缩小筛选范围。');
    //     }
    //     $targetIds = $query->pluck('id')->all();
    //     $service = $serviceClass::makeNew($targetIds, \Auth::user());
    //     $service->dispatch();
    //     return $service->getTotalTargetNum();
    // }
    // public function index(Request $request)
    // {
    //     $query = $this->getQueries($request);
    //     $records = $query->orderBy('id', 'desc')->paginate(request('perPage', 20));
    //     $warehouseId = $request->inputValueEmptyDefault('warehouseId', BulkCommodity::currentWarehouse());
    //     foreach ($records as &$record) {
    //         $record['commodity']['total_mounted_count'] = $record->commodity->warehouseMountedCountRealTime($warehouseId);
    //     }

    //     return $this->response($records);
    // }

    // // 确认
    // public function confirm(Request $request, $id)
    // {
    //     $commodityDiscard = BulkCommodityDiscard::find($id);
    //     if (empty($commodityDiscard) || $commodityDiscard->state != BulkCommodityDiscard::STATE_DRAFT || $commodityDiscard->user_id != Auth::user()->id) {
    //         return $this->response([], '当前状态不能确认', 400);
    //     }
    //     $commodityDiscard->confirm();
    //     return $this->response();
    // }

    // // 确认前可修改弃置数量
    // public function update(Request $request, $id)
    // {
    //     $this->validate($request, [
    //         'count' => 'integer|required',
    //         'warehouseId' => 'integer',
    //     ]);
    //     $count = $request->input('count');
    //     $warehouseId = $request->inputValueEmptyDefault('warehouseId', BulkCommodity::currentWarehouse());
    //     $commodityDiscard = BulkCommodityDiscard::find($id);
    //     if (empty($commodityDiscard) || $commodityDiscard->state != BulkCommodityDiscard::STATE_DRAFT || $commodityDiscard->user_id != Auth::user()->id) {
    //         return $this->response([], '当前状态不能修改', 400);
    //     }
    //     $commodity = BulkCommodity::find($commodityDiscard->commodity_id);
    //     $warehouseMountedCount = $commodity->availableCount($warehouseId);
    //     if ($count > $warehouseMountedCount) {
    //         return $this->response([], '商品库存不足(只能从非转运储位,且未锁定库存中弃置)', 400);
    //     }
    //     $commodityDiscard->count = $count;
    //     $commodityDiscard->save();

    //     return $this->response();
    // }

    // // 创建弃置订单
    // public function create(Request $request)
    // {
    //     $this->validate($request, [
    //         'commodityId' => 'integer|required',
    //         'count' => 'integer',
    //     ]);
    //     $commodityId = $request->input('commodityId');
    //     /** @var BulkCommodity $commodity */
    //     /** @psalm-var  BulkCommodity $commodity */
    //     $commodity = BulkCommodity::find($commodityId);
    //     $count = $request->get('count', 0);
    //     $warehouseId = $request->inputValueEmptyDefault('warehouseId', BulkCommodity::currentWarehouse());

    //     $warehouseMountedCount = $commodity->availableCount($warehouseId);
    //     Helper::writeLog('debug', 'DISCARD start: comId=' . $commodityId . '| count=' . $count . '| wId=' . $warehouseId . '| warehouseMountedCount=' . $warehouseMountedCount);
    //     if ($count > $warehouseMountedCount) {
    //         return $this->response([], '商品库存不足(只能从非转运储位,且未锁定库存中弃置)', 400);
    //     }
    //     BulkCommodityDiscard::create([
    //         'commodity_id' => $commodityId,
    //         'user_id' => $commodity->user_id,
    //         'warehouse_id' => $warehouseId,
    //         'count' => $count,
    //         'state' => BulkCommodityDiscard::STATE_DRAFT,
    //     ]);
    //     return $this->response();
    // }
    // public function cancel($id)
    // {
    //     $commodityDiscard = BulkCommodityDiscard::find($id);
    //     if (empty($commodityDiscard) || $commodityDiscard->state != BulkCommodityDiscard::STATE_DRAFT || $commodityDiscard->user_id != Auth::user()->id) {
    //         return $this->response([], '当前状态不能作废', 400);
    //     }
    //     $commodityDiscard->delete();
    //     return $this->response();
    // }

    // /**
    //  * 批量作废
    //  */
    // public function batchCancel(Request $request)
    // {
    //     try {
    //         $totalTargetNum = $this->dealBatchQueries($request, BTaskBulkCommodityDiscardCancel::class);
    //     } catch (LogicException $exception) {
    //         return $this->response([], $exception->getMessage(), 400);
    //     }
    //     return $this->response(['totalTargetNum' => $totalTargetNum]);
    // }
    // /**
    //  * 批量确认
    //  */
    // public function batchConfirm(Request $request)
    // {
    //     try {
    //         $totalTargetNum = $this->dealBatchQueries($request, BTaskBulkCommodityDiscardConfirm::class);
    //     } catch (LogicException $exception) {
    //         return $this->response([], $exception->getMessage(), 400);
    //     }
    //     return $this->response(['totalTargetNum' => $totalTargetNum]);
    // }
}
