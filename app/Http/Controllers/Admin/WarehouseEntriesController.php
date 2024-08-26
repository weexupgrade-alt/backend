<?php

namespace App\Http\Controllers\Admin;

use App\BulkCommodity;
use App\Exceptions\LogicException;
use App\Helper;
use App\Http\Controllers\Traits\AdminWarehouseEntriesController;
use App\Http\Requests\Admin\WarehouseEntries\EntryDetailRequest;
use App\Http\Requests\Admin\WarehouseEntries\ShelvesStorageInfoRequest;
use App\Jobs\Temu\WarehouseStockApplyReceived;
use App\Models\TemuSkuMap;
use App\Models\WarehouseEntriesStockTakeBox;
use App\Rules\SnowflakeId;
use App\Services\BackendTask\BTaskAdminWarehouseEntriesDelete;
use App\Services\Inventory\StorageManager\ShelvesManager;
use App\Services\Inventory\StorageManager\StorageManager;
use App\Services\Inventory\StorageManager\TransportShelvesManager;
use App\Services\WeChatService;
use App\Traits\DataTypeSwitchModelTrait;
use App\WarehouseEntriesStocktake;
use App\WarehouseEntriesStocktakeItem;
use App\WarehouseEntry;
use App\WarehousesStorage;
use App\WarehousesStorageCommodity;
use App\WxUser;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class WarehouseEntriesController extends BaseController
{
    use AdminWarehouseEntriesController;
    use DataTypeSwitchModelTrait;

    protected function currentUser()
    {
        return \Auth::guard('admin')->user();
    }

    public function doPutAway(Request $request)
    {
        $id = $request->input('id');
        $res = null;

        /** @var WarehouseEntry $entry */
        $entry = $this->findResourceById($id);

        // 是否为转运，转运头程占据转运专用的箱子储位或卡车储位
        $isTransport = $entry->is_transport ?? null;
        /**
         * 货柜规格，和是否有当前卸柜费的判断和存储移到了清点环节进行
         */
        // 验证上架数据
        Validator::make(
            $request->all(),
            $isTransport ? StorageManager::validateTransportShelvesArray() : array_merge(
                StorageManager::validateShelvesArray(),
                // 新增关于 stocktake_item_id 的验证，此验证只针对小包头程上架
                [
                    'shelves_data.*.stocktake_item_id' => [
                        'required',
                        'min:1',
                        new SnowflakeId('清点详情'),
                    ]
                ]
            ),
            array_merge(
                StorageManager::validateShelvesErrorMessageArray(),
                [
                    'shelves_data.*.stocktake_item_id.required' => '清点详情字段必须填写',
                ]
            )
        )->validate();
        // 上架数据
        $shelvesData = $request->input('shelves_data', null);
        if (empty($shelvesData) || !is_array($shelvesData)) {
            return $this->response([], '上架数据不存在，或者格式错误', 400);
        }
        // 上架对应清点单id
        $stockTakeId = $request->input('stocktake_id', null);
        if (empty($stockTakeId)) {
            return $this->response([], '对应清点单数据未传递', 400);
        }

        if (!$entry) {
            return $this->response([], '未找到对应的入库单，请核对', 404);
        }

        // 是否为卡车批次以及实到的卡板数（每个卡板包含多个箱子，每个卡板对应一个卡车储位）
        $isTruck = $entry->is_truck ?? null;
        $arrivedTruckCount = $entry->arrived_truck_count ?? null;

        // 验证上架数据和清点数据是否一致
        StorageManager::validateStockTakeAndPutAwayDataAgree($stockTakeId, $shelvesData, $isTransport, $isTruck, $arrivedTruckCount);

        /**
         * 货柜规格相关的判断与录入放到了清点环节
         */

        // 执行上架操作之前，锁定准备上架的这批储位
        $storageNumberList = collect($shelvesData)->pluck('storage_area', 'container_id')->toArray();
        $storageManager = new StorageManager();
        // 查看 是否有其他管理员正在执行上架操作
        $storageManager->batchStorageIsLock($storageNumberList, $entry->warehouse_id);

        try {
            DB::transaction(function () use (&$res, $storageManager, $storageNumberList, $entry, $shelvesData, $stockTakeId, $isTransport) {
                // 进行尝试占用的判断，查看这批上架是否符合规范
                WarehousesStorage::tryHoldJudge($shelvesData, $entry->warehouse_id, $isTransport);
                // 储位排他锁
                $storageManager->exclusiveBatchStorageLock(
                    StorageManager::SOURCE_TYPE_PUTAWAY,
                    $entry->id,
                    WarehouseEntry::class,
                    \auth()->id(),
                    $entry->warehouse_id,
                    $shelvesData
                );
                $res = $entry->runCharge([$shelvesData, $stockTakeId, $isTransport]);

                // 解除储位锁定
                $storageManager->batchStorageDeleteLock($storageNumberList, $entry->warehouse_id, StorageManager::SOURCE_TYPE_PUTAWAY);
            });
            if (TemuSkuMap::where('user_id', $entry->user_id)->exists()) {
                // 上架数量变更推送 事务提交后在触发，可能会多次触发 因为可以多次清点 多次上架
                WarehouseStockApplyReceived::dispatch($entry->toArray())->onQueue('temu:warehouse-stock-apply-received');
            }
        } catch (\Throwable $e) {
            // 解除储位锁定
            $storageManager->batchStorageDeleteLock($storageNumberList, $entry->warehouse_id, StorageManager::SOURCE_TYPE_PUTAWAY);
            // 记录下系统级异常错误信息
            if ($e instanceof \Exception) {
                Helper::writeLog('warehouse_3_0_error_info', json_encode(['小包头程上架异常', $e->getMessage(), $e->getTraceAsString()]));
            }
            throw $e;
        }

        try {
            $wxUser = WxUser::where('user_id', $entry->user_id)->first();
            if ($wxUser) {
                $wechatService = new WeChatService();

                $params = [
                    'first' => ['value' => '头程：' . $entry->entryId . '已上架'],
                    'keyword1' => ['value' => Carbon::now()->toDateTimeString()],
                    'keyword2' => ['value' => $entry->warehouse->getAddress()],
                ];
                $templateId = config('weixin.template.warehousing_notice');
                $wechatService->sendTpl($templateId, $params, $wxUser->openid);
            }
        } catch (\Exception $exception) {
            Helper::WriteLog('send_error', 'Common:' . $exception->getMessage());
        }

        return $this->response($res);
    }

    public function spreadBatchDelete(Request $request)
    {
        //只有某些状态的订单可以作废。
        $currentState = $request->input('state');
        if (!$currentState || !in_array($currentState, WarehouseEntry::adminCanDeleteStates())) {
            throw new LogicException('请先选择合适的状态。');
        } else {
            return $this->spreadBatchCommonDeal($request, $currentState, BTaskAdminWarehouseEntriesDelete::class);
        }
    }

    public function entryDetail($id, EntryDetailRequest $request)
    {
        /** @var WarehouseEntry $res */
        $res = WarehouseEntry::find($id);
        $data = [];

        if (isset($res->items)) {
            $items = $res->items;

            foreach ($items as $item) {
                if (isset($data[$item->barCode])) {
                    $data[$item->barCode]['count'] = $data[$item->barCode]['count'] + $item->count;
                    $data[$item->barCode]['mounted_count'] = $data[$item->barCode]['mounted_count'] + $item->mounted_count;
                    $data[$item->barCode]['real_count'] = $data[$item->barCode]['real_count'] + $item->real_count;
                    $data[$item->barCode]['unqualified_count'] = $data[$item->barCode]['unqualified_count'] + $item->unqualified_count;
                } else {
                    $row['barCode'] = $item->barCode;
                    $row['SKU'] = $item->SKU;
                    $row['declareChineseName'] = $item->declareChineseName;
                    $row['declareEnglishName'] = $item->declareEnglishName;
                    $row['count'] = $item->count;
                    $row['mounted_count'] = $item->mounted_count;
                    $row['real_count'] = $item->real_count;
                    $row['unqualified_count'] = $item->unqualified_count;
                    $row['put_on_at'] = '';

                    // 获取上架情况
                    $info = WarehousesStorageCommodity::where("warehouse_id", $res->warehouse_id)->where("user_id", $res->user_id)
                        ->where("commodity_id", $item->commodity_id)->first();

                    if ($info) {
                        $row['put_on_at'] = $info->put_on_at;
                    }


                    $data[$item->barCode] = $row;
                }
            }
        }


        return $this->response($data);
    }


    /**
     * 获取上架单储位推荐信息
     * @param ShelvesStorageInfoRequest $request
     * @return JsonResponse
     * @throws LogicException
     */
    public function shelvesStorageInfo(ShelvesStorageInfoRequest $request)
    {
        $data = [
            'data' => [],
            'total' => 0,
        ];
        $stockTakeId = $request->input('stocktake_id', null);
        $count = $request->input('count', null);
        $warehouseId = $request->input('warehouse_id', null);
        $barCode = $request->input('barCode', null);
        $sourceId = $request->input('source_id', null);
        $sourceType = $request->input('source_type', null);
        // 是否批量根据清点数据来进行储位推荐
        $isBatch = $request->input('is_batch_stocktake', null);
        // 针对传递的数据判断是否可以推荐储位
        if (empty($stockTakeId)) {
            if (empty($count) || empty($warehouseId) || empty($barCode)) {
                throw new LogicException('关键参数缺失');
            }
        }
        DB::transaction(function () use (&$data, $barCode, $warehouseId, $count, $sourceType, $sourceId, $stockTakeId, $isBatch) {
            $dataType = $this->getResourceModelDataType();
            if (!empty($stockTakeId)) {
                // 这里要分出来一个分支，如果是批量根据清点数据来进行储位推荐，那么这里要查出来多个清点单
                if ($isBatch) {
                    $stockTakeIds = explode(',', $stockTakeId);
                    $stockTakes = WarehouseEntriesStocktake::query()->whereIn('id', $stockTakeIds)->get();

                    // 查询所有清点详情
                    $stockTakeItems = WarehouseEntriesStocktakeItem::query()
                        ->whereIn('stocktake_id', $stockTakes->pluck('id')->toArray())
                        ->get();

                    // 首先看下这批过来的清点单 是否有不同仓库的
                    if ($stockTakeItems->pluck('warehouse_id')->unique()->count() > 1) {
                        throw new LogicException('不可以同时推荐多个仓库仓库的清点单');
                    }

                    // 继续整理出来所有产品数据，将其产品数据汇总
                    $source = $stockTakes->first()->source;
                    $warehouseId = $stockTakeItems->first()->warehouse_id;
                    // 开始循环整理所有数据
                    $shelvesPreData = $stockTakeItems->groupBy('commodity_id')->map(function ($items) {
                        $first = $items->first();
                        $first->count = $items->sum('count');
                        return $first;
                    })
                    ->values();

                    foreach ($shelvesPreData as $stockTakeItem) {
                        $manager = new ShelvesManager($dataType, $stockTakeItem->commodity_id, $warehouseId, $stockTakeItem->count, $source, $stockTakeItem->commodity_id);
                        $shelvesStorageInfo = $manager->shelvesStorageInfo();
                        foreach ($shelvesStorageInfo as $key => $info) {
                            $shelvesStorageInfo[$key]['stock_count'] = $stockTakeItem->count;
                            $shelvesStorageInfo[$key]['stocktake_item_id'] = $stockTakeItem->id;
                        }
                        $data['data'] = array_merge_recursive($data['data'], $shelvesStorageInfo);
                        $data['total'] += 1;
                    }
                } else {
                    // 走从清点单来查询推荐信息
                    /** @var WarehouseEntriesStocktake $stockTake */
                    $stockTake = WarehouseEntriesStocktake::query()->find($stockTakeId);
                    if ($stockTake == null) {
                        throw new LogicException('没有查找到清点数据');
                    }

                    // 修改清点单状态
                    if ($stockTake->canRunEvent('wait_put')) {
                        $stockTake->runEvent('wait_put');
                    }

                    if (!$stockTake->is_transport) {
                        //非转运推荐
                        //count=0的清点不需要推荐储位
                        $stockTakeItems = WarehouseEntriesStocktakeItem::query()->where('stocktake_id', $stockTakeId)->where("count", ">", 0)->get();
                        if ($stockTakeItems->isEmpty()) {
                            throw new LogicException('清点数据商品数据为空');
                        }

                        foreach ($stockTakeItems as $stockTakeItem) {
                            $manager = new ShelvesManager($dataType, $stockTakeItem->commodity_id, $stockTakeItem->warehouse_id, $stockTakeItem->count, $stockTake->source, $stockTake->source_id);
                            $shelvesStorageInfo = $manager->shelvesStorageInfo();
                            foreach ($shelvesStorageInfo as $key => $info) {
                                $shelvesStorageInfo[$key]['stock_count'] = $stockTakeItem->count;
                                $shelvesStorageInfo[$key]['stocktake_item_id'] = $stockTakeItem->id;
                            }
                            $data['data'] = array_merge_recursive($data['data'], $shelvesStorageInfo);
                            $data['total'] += 1;
                        }
                    } else {
                        //转运推荐：未放满的已占据储位（最多20个储位）+ 1个新的未占据储位（只能是密集区和卡板区）
                        $entry = $this->findResourceById($stockTake->source_id);
                        if (!$entry) {
                            throw new LogicException('未找到对应的入库单，请核对');
                        }
                        //转运箱子详情表
                        $stockTakeBoxs = WarehouseEntriesStockTakeBox::query()->with(['box' => function ($query) {
                            $query->select('id', 'boxId', 'state');
                        }])->where('stocktake_id', $stockTakeId)->select(['box_id', 'id', 'stocktake_id'])->get();
                        if ($stockTakeBoxs->isEmpty()) {
                            throw new LogicException('清点数据箱子数据为空');
                        }

                        $manager = new TransportShelvesManager($dataType, 0, $entry->warehouse_id, $stockTakeBoxs->count(), $stockTake->source, $stockTake->source_id, $entry->user_id, $stockTake->is_transport);
                        $shelvesStorageInfo = $manager->shelvesStorageInfo();
                        $data['data'] += $shelvesStorageInfo;
                        $data['stock_take_boxes'] = $stockTakeBoxs;
                        $data['total'] += 1;
                    }
                }
            } else {
                // 走单个商品推荐
                /** @var BulkCommodity $commodity */
                $commodity = $this->modelCommodityQuery($dataType)->where('barCode', $barCode)->first();
                $manager = new ShelvesManager($this->getResourceModelDataType(), $commodity->id, $warehouseId, $count, $sourceType, $sourceId);
                $shelvesStorageInfo = $manager->shelvesStorageInfo();
                $data['data'] += $shelvesStorageInfo;
                $data['total'] += 1;
            }
        });
        $data['total'] = count($data['data']);
        // 在返回之前，查看本次推荐的储位当中是否有缓存的储位，现阶段是一个总览的显示，不用每个储位的缓存时间都拉出来，
        $cacheStorageTime = collect($data['data'])->max('cacheStorageTime');
        $data['cacheStorageTime'] = $cacheStorageTime;
        return $this->response(compact('data'));
    }
}
