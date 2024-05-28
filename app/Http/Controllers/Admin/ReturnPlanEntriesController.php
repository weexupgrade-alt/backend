<?php

/**
 * Created by PhpStorm.
 * User: iannil
 * Date: 2017/8/20
 * Time: 上午2:46.
 */

namespace App\Http\Controllers\Admin;

use App\BulkStorageBox;
use App\BulkWarehouseEntry;
use App\BulkWarehousesPutStorageBatch;
use App\BulkWarehouseStorage;
use App\Exceptions\InventoryException;
use App\Exceptions\LogicException;
use App\Helper;
use App\ReturnPlanEntry;
use App\ReturnPlanEntryBox;
use App\ReturnPlanEntryError;
use App\BulkWarehouseBox;
use App\BulkCommodity;
use App\Services\WeChatService;
use App\Traits\ImagesToPdf;
use App\WarehouseEntriesStocktake;
use App\WxUser;
use App\InventoryLog;
use App\Services\ExcelWriter\ReturnPlanEntryWriter;
use Carbon\Carbon;
use Illuminate\Http\Request;
use DB;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Redis;
use stdClass;

class ReturnPlanEntriesController extends BaseController
{
    use ImagesToPdf;

    public function list(Request $request)
    {
        $this->validate($request, [
            'queryUserId' => 'integer',
        ]);
        $queryUserId = $request->input('queryUserId');
        $queryState = $request->input('state');
        $queryDateRange = $request->input('queryDateRange');
        $multiOrderIdOrTrackingNo = $request->input('multiOrderIdOrTrackingNo');
        $warehouseId = $request->inputValueEmptyDefault('warehouseId', BulkCommodity::currentWarehouse());

        $exportExcel = $request->input('exportExcel', false);
        $ids = $request->input('ids', null);

        $ordersQuery = ReturnPlanEntry::query()
            ->orderBy('created_at', 'desc');

        if (!$exportExcel || ($exportExcel && !$ids)) {
            $ordersQuery->where('warehouse_id', $warehouseId);
        }

        if ($multiOrderIdOrTrackingNo) {
            $multiOrderIdOrTrackingNo = \explode(',', $multiOrderIdOrTrackingNo);
            $ordersQuery->where(function (Builder $query) use ($multiOrderIdOrTrackingNo) {
                $query->whereHas('boxes', function (Builder $_query) use ($multiOrderIdOrTrackingNo) {
                    return $_query->whereIn('trackingNumber', $multiOrderIdOrTrackingNo);
                })
                    ->orWhereIn('entryId', $multiOrderIdOrTrackingNo);
            });
        }

        if ($queryUserId) {
            $ordersQuery->where('user_id', $queryUserId);
        }

        if ($queryState) {
            if ($queryState == ReturnPlanEntry::SHOW_STATE_DELETED) {
                $ordersQuery->withTrashed()->whereNotNull('deleted_at');
            } else {
                $ordersQuery->where('state', $queryState);
            }
        }

        $startDate = null;
        $endDate = null;

        if ($queryDateRange) {
            list($startDate, $endDate) = explode(' - ', $queryDateRange);
            $from = Carbon::parse($startDate)->startOfDay();
            $to = Carbon::parse($endDate)->endOfDay();

            $ordersQuery->whereBetween('created_at', [$from, $to]);
        }

        if ($exportExcel) {
            if ($ids) {
                $ordersQuery->whereIn('id', explode(',', $ids));
            }

            return (new ReturnPlanEntryWriter($ordersQuery->with('warehouse')->get(), '退仓入库清单.csv'))->download();
        }

        $orders = $ordersQuery->paginate(request('perPage', 20));

        return $this->response($orders);
    }

    public function search(Request $request)
    {
        // 扫描进来的原始Tracking
        $query1 = $request->input('query1');
        // 使用tracking规范自动调整的Tracking
        $query2 = $request->input('query2');

        $box = ReturnPlanEntryBox::with([
            'entry',
            'items.commodity'
        ])
            ->whereHas('entry')
            ->where(function ($query) use ($query1, $query2) {
                $query->where('trackingNumber', $query1)
                    ->orWhere('trackingNumber', $query2);
            })
            ->first();

        if (!$box) {
            return $this->response();
        }

        // box所属退仓入库单是否属于当前仓库
        $warehouseId = BulkCommodity::currentWarehouse();
        if ($warehouseId != $box->entry->warehouse_id) {
            return $this->response([], '退仓计划属于仓库: ' . $box->entry->warehouse_id . ', 当前仓库为：' . $warehouseId, 422);
        }
        // 这里不能抛出异常，需要前端根据状态来决定 是可以清点 还是上架
//        if (!$box->canCheck()) {
//            return $this->response([], 'Tracking状态不正确: ' . $box->state, 422);
//        }

        if (!$box->entry->canCheck()) {
            return $this->response([], '退仓计划状态不正确: ' . $box->entry->state, 422);
        }

        return $this->response($box);
    }

    /**
     * 退仓计划根据清点来上架
     */
    public function doPutAway(Request $request)
    {
        $id = $request->input('id'); // 清点的 id
        /** @var WarehouseEntriesStocktake $stockTake */
        $stockTake = WarehouseEntriesStocktake::findOrFail($id);

        if ($stockTake->status != WarehouseEntriesStocktake::STATUS_WAIT_PUT) {
            throw new LogicException('清点状态不正确');
        }

        $barcodes = $stockTake->items->map(function ($item) {
            /** @var BulkCommodity $bulkCommodity */
            $bulkCommodity = BulkCommodity::find($item->commodity_id);
            return [
                'barcode' => $bulkCommodity->barCode,
                'count' => $item->count,
            ];
        });

        $isTruck = $request->json('isTruck');
        $isInboundFirst = $request->json('isInboundFirst', false);

        $warehouseId = BulkCommodity::currentWarehouse();

        $returnBox = $stockTake->items->first()->returnBox;


        $entry = $returnBox->entry;

        $warehouseBox = BulkWarehouseBox::build(
            $barcodes,
            $warehouseId,
            BulkWarehouseStorage::SOURCE_RETURN_PLAN_ENTRY,
            $returnBox->trackingNumber,
            [],
            [],
            $isTruck
        );

        DB::transaction(function () use ($stockTake, $entry, &$container, $returnBox, $warehouseBox, $isInboundFirst) {
            //创建上架批次记录
            $storageBatch = $this->createStorageBatch($warehouseBox, $entry);
            $warehouseBox->setMeta('storageBatch', $storageBatch);

            $manager = $warehouseBox->getInventoryManager(InventoryLog::CHANGE_METHOD_RETURN_PLAN_ENTRY);
            $manager->setMeta([
                'entry_no' => $entry->entryId,
                'entry_id' => $entry->id,
            ]);
            $manager->doInventory();
            $container = $manager->result;

            $returnBox->is_inbound_first = $isInboundFirst;

            $returnBox->save();
            $returnBox->performCheck($container->id);
            $returnBox->charge();

            $stockTake->runEvent("finished");
        });

        return $this->response($container);
    }

    /**
     * 退仓计划入库.
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function warehousePlan(Request $request)
    {

        return $this->doPutAway($request);

//        $tracking = $request->json('tracking');
//        $unExistBarcodes = $request->json('unExistBarcodes', []);
//        $barcodes = $request->json('barcodes', []);
//        $isTruck = $request->json('isTruck');
//        $isInboundFirst = $request->json('isInboundFirst');
//
//        $container = new stdClass();
//
//        $warehouseId = BulkCommodity::currentWarehouse();
//
//        $warehouseBox = BulkWarehouseBox::build(
//            $barcodes,
//            $warehouseId,
//            BulkWarehouseStorage::SOURCE_RETURN_PLAN_ENTRY,
//            $tracking,
//            $unExistBarcodes,
//            $isTruck
//        );
//
//        // 检查是否存在用户自建的退仓计划
//        $entryBox = ReturnPlanEntryBox::where('trackingNumber', $tracking)->first();
//
//        if ($entryBox) {
//            DB::transaction(function () use (&$container, $entryBox, $warehouseBox, $isInboundFirst) {
//                //创建上架批次记录
//                $storageBatch = $this->createStorageBatch($warehouseBox, $entryBox->entry);
//                $warehouseBox->setMeta('storageBatch', $storageBatch);
//
//                $manager = $warehouseBox->getInventoryManager(InventoryLog::CHANGE_METHOD_RETURN_PLAN_ENTRY);
//                $manager->setMeta([
//                    'entry_no' => $entryBox->entry->entryId,
//                    'entry_id' => $entryBox->entry->id,
//                ]);
//                $manager->doInventory();
//                $container = $manager->result;
//
//                $entryBox->is_inbound_first = $isInboundFirst;
//                $entryBox->save();
//                $entryBox->performCheck($container->id);
//                $entryBox->charge();
//            });
//        } else {
//            DB::transaction(function () use (&$container, $isTruck, $isInboundFirst, $tracking, $barcodes, $warehouseBox) {
//                //先创建上架批次记录，后面再给source Id 赋值。
//                $storageBatch = $this->createStorageBatch($warehouseBox, null);
//                $warehouseBox->setMeta('storageBatch', $storageBatch);
//
//                $entryAttributes = [
//                    'is_truck' => (bool)$isTruck,
//                    'is_inbound_first' => (bool)$isInboundFirst,
//                    'user_id' => $warehouseBox->userId(),
//                    'boxes_count' => 1,
//                ];
//                $entry = new ReturnPlanEntry($entryAttributes);
//                $entry->save();
//
//                $manager = $warehouseBox->getInventoryManager(InventoryLog::CHANGE_METHOD_RETURN_PLAN_ENTRY);
//                $manager->setMeta([
//                    'entry_no' => $entry->entryId,
//                    'entry_id' => $entry->id,
//                ]);
//                $manager->doInventory();
//                $container = $manager->result;
//
//                $boxAttributes = [
//                    'boxId' => 1,
//                    'trackingNumber' => $tracking,
//                    'container_id' => $container->id,
//                ];
//                $entry = ReturnPlanEntry::build($entry, $boxAttributes, $barcodes);
//
//                //给上架批次保存source id
//                $storageBatch->source_id = $entry->id;
//                $storageBatch->save();
//
//                $box = $entry->boxes()->first();
//                $box->is_inbound_first = $isInboundFirst;
//                $box->save();
//                $box->charge();
//            });
//        }
//
//        ReturnPlanEntryError::build($unExistBarcodes, $warehouseBox->userId(), $tracking, $warehouseId);
//
//        $box = ReturnPlanEntryBox::where('trackingNumber', $tracking)->first();
//        $newContainer = Redis::get('new_container_' . $box->entry->user_id);
//
//        $container->tracking = $tracking;
//
//        return $this->response($container);
    }

    protected function createStorageBatch(BulkWarehouseBox $warehouseBox, $entry = null)
    {
        //创建上架批次记录
        $storageBatch = new BulkWarehousesPutStorageBatch();
        $storageBatch->user_id = $warehouseBox->userId();
        $storageBatch->warehouse_id = $warehouseBox->warehouseId();
        //$storageBatch->type = $warehouseBox->storageType();
        $storageBatch->source = $warehouseBox->sourceFrom();
        $storageBatch->source_id = $entry ? $entry->id : null;
        $storageBatch->put_at = Carbon::now();
        $storageBatch->save();
        return $storageBatch;
    }

    public function showBox($boxId)
    {
        $box = ReturnPlanEntryBox::query()
            ->with('items.commodity')
            ->find($boxId);

        if (empty($box)) {
            throw new LogicException('box 详情未找到');
        }

        return $this->response($box);
    }

    public function destroy($id)
    {
        $entry = ReturnPlanEntry::query()->find($id);

        if ($entry->state != ReturnPlanEntry::STATE_CHECKED) {
            foreach ($entry->boxes as $box) {
                foreach ($box->items as $item) {
                    $item->delete();
                }
                $box->delete();
            }
            $entry->delete();

            return $this->response([], '删除成功');
        } else {
            return $this->response([], '已完成清点, 无法删除', 400);
        }
    }

    public function printLabel($id, $type)
    {
        $imageUrls = [];
        if ($type == 1) {
            $order = ReturnPlanEntry::find($id);
            $boxes = $order->boxes;
            foreach ($boxes as $box) {
                $imageUrls = array_merge($imageUrls, $order->getSortImage($box));
            }
        } else {
            $box = BulkStorageBox::where('tracking_no', $id)->first();
            $imageUrls = $box->entryBox->entry->getSortImage($box, true);
        }

        $file = $this->imagesToPdf($imageUrls);

        return redirect('/labels-dir/' . basename($file));
    }
}
