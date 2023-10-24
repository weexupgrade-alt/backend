<?php

namespace App\Http\Controllers\Admin;

use App\Commodity;
use App\Exceptions\LogicException;
use App\Helper;
use App\Http\Controllers\Traits\AdminWarehouseEntriesController;
use App\Http\Requests\Admin\WarehouseEntries\ShelvesStorageInfoRequest;
use App\Models\WarehouseStorageTask;
use App\Services\BackendTask\BTaskAdminWarehouseEntriesDelete;
use App\Services\Inventory\StorageManager\ShelvesManager;
use App\Services\Inventory\StorageManager\StorageManager;
use App\Services\WeChatService;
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

    protected function currentUser()
    {
        return \Auth::guard('admin')->user();
    }

    public function doPutAway(Request $request)
    {
        $id = $request->input('id');
        $res = null;

        /**
         * 货柜规格，和是否有当前卸柜费的判断和存储移到了清点环节进行
         */

        // 验证上架数据
        Validator::make(
            $request->all(),
            StorageManager::validateShelvesArray(),
            StorageManager::validateShelvesErrorMessageArray()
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

        /** @var WarehouseEntry $entry */
        $entry = $this->findResourceById($id);

        if (!$entry) {
            return $this->response([], '未找到对应的入库单，请核对', 404);
        }

        // 验证上架数据和清点数据是否一致
        StorageManager::validateStockTakeAndPutAwayDataAgree($stockTakeId, $shelvesData);

        /**
         * 货柜规格相关的判断与录入放到了清点环节
         */

        // 执行上架操作之前，锁定准备上架的这批储位
        $storageNumberList = collect($shelvesData)->pluck('container_id')->toArray();
        $storageManager = new StorageManager();
        // 查看 是否有其他管理员正在执行上架操作
        list($status, $msg) = $storageManager->batchStorageIsLock($storageNumberList, $entry->warehouse_id);
        if ($status) {
            return $this->response([], $msg, 400);
        }
        try {
            DB::transaction(function () use (&$res, $storageManager, $storageNumberList, $entry, $shelvesData, $stockTakeId) {
                // 没有其他人执行，那么就开始锁定
                $storageManager->batchStorageLock($storageNumberList, $entry->warehouse_id);

                // 进行尝试占用的判断，查看这批上架是否符合规范
                WarehousesStorage::tryHoldJudge($shelvesData, $entry->warehouse_id);
//            $res = $entry->runCharge([$commodities, $containerStandard, $hasLiveUnloadingCharge, $shelvesData]);
                $res = $entry->runCharge([$shelvesData, $stockTakeId]);

                // 解除储位锁定
                $storageManager->batchStorageDeleteLock($storageNumberList, $entry->warehouse_id);
            });
        } catch (\Exception $exception) {
            // 解除储位锁定
            $storageManager->batchStorageDeleteLock($storageNumberList, $entry->warehouse_id);
//            print_r($exception->getTraceAsString());die;
            throw new LogicException($exception->getMessage());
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

    public function entryDetail($id)
    {
        /** @var WarehouseEntry $res */
        $res = WarehouseEntry::query()->find($id);
        // 拿取清点单
        $warehouseEntriesStockTakeIds = WarehouseEntriesStocktake::query()
//            ->where('status', WarehouseEntriesStocktake::STATUS_FINISHED)
            ->where('source', WarehouseEntriesStocktake::SOURCE_TYPE_WAREHOUSE_ENTRIES)
            ->where('source_id', $res->id)
            ->pluck('id')
            ->toArray();

        // 拿取清点单详情
        $items = WarehouseEntriesStocktakeItem::query()
            ->whereIn('stocktake_id', $warehouseEntriesStockTakeIds)
            ->get();

        $data = [];

        if ($items->isNotEmpty()) {
            // note: 这里其实有个问题，只有商品清点过后，$items 才不为空，才能展示详情
            foreach ($items as $item) {
                $commodity = $item->commodity;
                $barCode = $commodity->barCode;
                if (isset($data[$barCode])) {
                    $data[$barCode]['mounted_count'] = $data[$barCode]['mounted_count'] + $item->count;
                    $data[$barCode]['real_count'] = $data[$barCode]['count'] + $item->count;
                    $data[$barCode]['unqualified_count'] = $data[$barCode]['unqualified_count'] + $item->unqualified_count;
                } else {
                    $row['barCode'] = $barCode;
                    $row['SKU'] = $commodity->SKU;
                    $row['declareChineseName'] = $commodity->declareChineseName;
                    $row['declareEnglishName'] = $commodity->declareEnglishName;
                    $row['count'] = $res->total_items_count;
                    $row['mounted_count'] = $item->count;
                    $row['real_count'] = $item->count;
                    $row['unqualified_count'] = $item->unqualified_count;
                    $row['put_on_at'] = '';

                    // 获取上架情况
                    $info = WarehousesStorageCommodity::where("warehouse_id", $res->warehouse_id)->where("user_id", $res->user->id)
                        ->where("commodity_id", $item->commodity_id)->first();

                    if ($info) {
                        $row['put_on_at'] = $info->put_on_at;
                    }
                    $data[$barCode] = $row;
                }
            }
        } elseif ($res->created_at <= "2023-10-22" || $items->isEmpty()) {
            // 如果订单在储位 3.0 上线之前就存在，那么应用老数据老展示详情
            // 或者是清点单为空，那么也展示老数据 --这一条主要避免清点单为空时，展示不出数据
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
                    $info = WarehousesStorageCommodity::where("warehouse_id", $res->warehouse_id)->where("user_id", $res->user->id)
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
     * 获取此头程单可上架储位信息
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
        // 针对传递的数据判断是否可以推荐储位
        if (empty($stockTakeId)) {
            if (empty($count) || empty($warehouseId) || empty($barCode)) {
                throw new LogicException('关键参数缺失');
            }
        }
        DB::transaction(function () use (&$data, $barCode, $warehouseId, $count, $sourceType, $sourceId, $stockTakeId) {
            if (!empty($stockTakeId)) {
                // 走从清点单来查询推荐信息
                /** @var WarehouseEntriesStocktake $stockTake */
                $stockTake = WarehouseEntriesStocktake::query()->find($stockTakeId);
                if ($stockTake == null) {
                    throw new LogicException('没有查找到清点数据');
                }

                $stockTakeItems = WarehouseEntriesStocktakeItem::query()->where('stocktake_id', $stockTakeId)->get();
                if ($stockTakeItems->isEmpty()) {
                    throw new LogicException('清点数据商品数据为空');
                }
                // 修改清点单状态
                if ($stockTake->canRunEvent('wait_put')) {
                    $stockTake->runEvent('wait_put');
                }

                foreach ($stockTakeItems as $stockTakeItem) {
                    $manager = new ShelvesManager($stockTakeItem->commodity_id, $stockTakeItem->warehouse_id, $stockTakeItem->count, $stockTake->source, $stockTake->source_id);
                    $shelvesStorageInfo = $manager->shelvesStorageInfo();
                    foreach ($shelvesStorageInfo as $key => $info) {
                        $shelvesStorageInfo[$key]['stock_count'] = $stockTakeItem->count;
                    }
                    $data['data'] = array_merge_recursive($data['data'], $shelvesStorageInfo);
                    $data['total'] += 1;
                }
            } else {
                // 走单个商品推荐
                $commodity = Commodity::query()->where('barCode', $barCode)->first();
                $manager = new ShelvesManager($commodity->id, $warehouseId, $count, $sourceType, $sourceId);
                $shelvesStorageInfo = $manager->shelvesStorageInfo();
                $data['data'] += $shelvesStorageInfo;
                $data['total'] += 1;
            }
        });
        $data['total'] = count($data['data']);
        return $this->response(compact('data'));
    }
}
