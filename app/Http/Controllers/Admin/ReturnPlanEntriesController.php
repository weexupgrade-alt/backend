<?php

/**
 * Created by PhpStorm.
 * User: iannil
 * Date: 2017/8/20
 * Time: 上午2:46
 */

namespace App\Http\Controllers\Admin;

use App\BulkStorageBox;
use App\BulkWarehouseStorage;
use App\Exceptions\InventoryException;
use App\Helper;
use App\ReturnPlanEntry;
use App\ReturnPlanEntryBox;
use App\ReturnPlanEntryError;
use App\BulkWarehouseBox;
use App\BulkCommodity;
use App\Services\WeChatService;
use App\Traits\ImagesToPdf;
use App\WxUser;
use App\InventoryLog;
use App\Services\ExcelWriter\ReturnPlanEntryWriter;
use Carbon\Carbon;
use Illuminate\Http\Request;
use DB;
use Illuminate\Support\Facades\Redis;

class ReturnPlanEntriesController extends BaseController
{
    use ImagesToPdf;

    public function index()
    {
        return view('admin.return-plan-entries.index');
    }

    public function list(Request $request)
    {
        $queryUserId = $request->input('queryUserId');
        $queryState = $request->input('queryState');
        $queryDateRange = $request->input('queryDateRange');
        $queryTrackingNo = $request->input('queryTrackingNo');
        $warehouseId = $request->input('warehouseId', BulkCommodity::currentWarehouse());

        $exportExcel = $request->input('exportExcel', false);
        $ids = $request->input('ids', null);

        $ordersQuery = ReturnPlanEntry::query()
            ->orderBy('created_at', 'desc')
            ->where('warehouse_id', $warehouseId);

        if ($queryTrackingNo) {
            $ordersQuery->whereHas('boxes', function ($query) use ($queryTrackingNo) {
                return $query->where('trackingNumber', $queryTrackingNo);
            });
        }

        if ($queryUserId) {
            $ordersQuery->where('user_id', $queryUserId);
        }

        if ($queryState) {
            if ($queryState == 'deleted') {
                $ordersQuery->whereNotNull('deleted_at');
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

            return (new ReturnPlanEntryWriter(
                ['resources' => $ordersQuery->get()],
                '退仓入库清单.csv'
            ))->download();
        }

        $orders = $ordersQuery->paginate(50);

        return view('admin.return-plan-entries.list', compact(
            'orders',
            'queryTrackingNo',
            'queryUserId',
            'queryState',
            'queryDateRange',
            'startDate',
            'endDate',
            'warehouseId'
        ));
    }

    public function search(Request $request)
    {
        // 扫描进来的原始orderID或Tracking
        $query1 = $request->input('query1');
        // 使用tracking规范自动调整的Tracking
        $query2 = $request->input('query2');

        $box = ReturnPlanEntryBox::with('entry', 'items.commodity')
            ->whereHas('entry')
            ->where(function ($query) use ($query1, $query2) {
                $query->where('trackingNumber', $query1)
                    ->orWhere('trackingNumber', $query2);
            })
            ->first();

        if (!$box) {
            return response()->json();
        }

        if (!$box->canCheck()) {
            return response()->json(['message' => 'Tracking状态不正确: ' . $box->state], 422);
        }

        if (!$box->entry->canCheck()) {
            return response()->json(['message' => '退仓计划状态不正确: ' . $box->entry->state], 422);
        }

        return response()->json($box->toArray());
    }

    /**
     * 退仓计划入库
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function warehousePlan(Request $request)
    {
        $tracking = $request->json('tracking');
        $unExistBarcodes = $request->json('unExistBarcodes', []);
        $barcodes = $request->json('barcodes', []);
        $isTruck = $request->json('isTruck');
        $isInboundFirst = $request->json('isInboundFirst');

        $container = null;

        if (!$tracking) {
            throw new InventoryException("退仓扫描追踪号tracking不可为空");
        }

        //检查tracking是否存在
        $hasTracking = BulkStorageBox::where('tracking_no', $tracking)->count();
        if ($hasTracking) {
            return response()->json(['message' => '追踪号:' . $tracking . '已存在，不能重复入库'], 422);
        }

        $warehouseBox = BulkWarehouseBox::build(
            $barcodes,
            BulkCommodity::currentWarehouse(),
            BulkWarehouseStorage::SOURCE_RETURN_PLAN_ENTRY,
            $tracking,
            $unExistBarcodes,
            $isTruck
        );

        if (!empty($barcodes)) {
            // 检查是否存在用户自建的退仓计划
            $entryBox = ReturnPlanEntryBox::where('trackingNumber', $tracking)->first();

            if ($entryBox) {
                if (!$entryBox->canCheck()) {
                    return response()->json(['message' => 'Tracking状态不正确: ' . $entryBox->state], 422);
                }

                if (!$entryBox->entry->canCheck()) {
                    return response()->json(['message' => '退仓计划状态不正确: ' . $entryBox->entry->state], 422);
                }

                DB::transaction(function () use (&$container, $entryBox, $warehouseBox) {
                    $manager = $warehouseBox->getInventoryManager(InventoryLog::CHANGE_METHOD_RETURN_PLAN_ENTRY);
                    $manager->doInventory();
                    $container = $manager->result;

                    $entryBox->performCheck($container->id);
                    $entryBox->entry->charge();
                });
            } else {
                DB::transaction(function () use (&$container, $isTruck, $isInboundFirst, $tracking, $barcodes, $unExistBarcodes, $warehouseBox) {
                    $manager = $warehouseBox->getInventoryManager(InventoryLog::CHANGE_METHOD_RETURN_PLAN_ENTRY);
                    $manager->doInventory();
                    $container = $manager->result;

                    $entryAttributes = [
                        'is_truck' => !!$isTruck,
                        'is_inbound_first' => !!$isInboundFirst,
                        'user_id' => $warehouseBox->userId(),
                        'boxes_count' => 1,
                    ];
                    $boxAttributes = [
                        "boxId" => 1,
                        "trackingNumber" => $tracking,
                        "container_id" => $container->id,
                    ];

                    $entry = ReturnPlanEntry::build($entryAttributes, $boxAttributes, $barcodes);
                    // TODO 异常条码要在Manager里单独合并 寻找更好的办法
                    $entry->charge($unExistBarcodes);
                });
            }
        }

        ReturnPlanEntryError::build($unExistBarcodes, $warehouseBox->userId(), $tracking);

        if (!empty($barcodes)) {
            $box = ReturnPlanEntryBox::where('trackingNumber', $tracking)->first();
            $newContainer = Redis::get('new_container_' . $box->entry->user_id);

            $wxUser = WxUser::where('user_id', $box->entry->user_id)->first();
            if ($wxUser) {
                if ($box) {
                    try {
                        $wechatService = new WeChatService();
                        $params = [
                            "first" => ["value" => '退仓订单：' . $box->entry->entryId . "已上架"],
                            "keyword1" => ["value" => Carbon::now()->toDateTimeString()],
                            "keyword2" => ["value" => '3015 S Archer Ave']
                        ];
                        $templateId = config('weixin.template.warehousing_notice');
                        $wechatService->sendTpl($templateId, $params, $wxUser->openid);
                    } catch (\Exception $exception) {
                        Helper::custom_logs('send_error', "rp:" . $exception->getMessage());
                    }
                }

                if ($newContainer) {
                    try {
                        $wechatService = new WeChatService();
                        $params = [
                            "first" => ["value" => '你好，你的仓位的使用时间还剩15天。'],
                            "keyword1" => ["value" => '3015 S Archer Ave'],
                            "keyword2" => ["value" =>  $container],
                            "keyword3" => ["value" => Carbon::now()->toDateString()],
                            "keyword4" => ["value" => Carbon::now()->addDays(15)->toDateString()],
                        ];

                        $templateId = config('weixin.template.store_expire_notice');
                        $wechatService->sendTpl($templateId, $params, $wxUser->openid);
                    } catch (\Exception $exception) {
                        Helper::custom_logs('send_error', "rp:" . $exception->getMessage());
                    }
                }
            }
        }

        $container->tracking = $tracking;
        return response()->json($container);
    }

    public function showBox($boxId)
    {
        $box = ReturnPlanEntryBox::query()->find($boxId);
        return view('admin.return-plan-entries.box', compact('box'));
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
            Helper::flashMessage('删除成功');
        } else {
            Helper::flashMessage('已完成清点 无法删除', 'danger');
        }

        return back();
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
