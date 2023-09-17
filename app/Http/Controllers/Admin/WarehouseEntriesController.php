<?php

namespace App\Http\Controllers\Admin;

use App\Commodity;
use App\Exceptions\LogicException;
use App\Helper;
use App\Http\Controllers\Traits\AdminWarehouseEntriesController;
use App\Http\Requests\Admin\WarehouseEntries\ShelvesStorageInfoRequest;
use App\Services\BackendTask\BTaskAdminWarehouseEntriesDelete;
use App\Services\Inventory\StorageManager\ShelvesManager;
use App\Services\Inventory\StorageManager\StorageManager;
use App\Services\WeChatService;
use App\WarehouseEntry;
use App\WarehousesStorage;
use App\WarehousesStorageCommodity;
use App\WxUser;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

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

        // 货柜规格，影响头程计费
        $containerStandard = $request->input('containerStandard');
//        $commodities = $request->input('commodities');
        // 是否有当场卸柜费
        $hasLiveUnloadingCharge = $request->input('hasLiveUnloadingCharge', false);
        // 上架数据
        $shelvesData = $request->input('shelvesData', null);
        if (empty($shelvesData) || !is_array($shelvesData)) {
            return $this->response([], '上架数据不存在，或者格式错误', 400);
        }

        /** @var WarehouseEntry $entry */
        $entry = $this->findResourceById($id);

        if (!$entry) {
            return $this->response([], '未找到对应的入库单，请核对', 404);
        }

        if (!$containerStandard && $entry->entry_type == WarehouseEntry::TYPE_FULL) {
            return $this->response([], '货柜规格必填', 400);
        }

        if ($entry->state == WarehouseEntry::STATE_ON_SHELVES && $entry->container_standard != $containerStandard) {
            return $this->response([], '该入库单已上架且设置货柜规格为' . $entry->container_standard . '，不可修改为' . $containerStandard, 400);
        }

        // 执行上架操作之前，锁定准备上架的这批储位
        $storageNumberList = collect($shelvesData)->pluck('containerId')->toArray();
        $storageManager = new StorageManager();
        // 查看 是否有其他管理员正在执行上架操作
        list($status, $msg) = $storageManager->batchStorageIsLock($storageNumberList, $entry->warehouse_id);
        if ($status) {
            return $this->response([], $msg, 400);
        }

        try {
            // 没有其他人执行，那么就开始锁定
            $storageManager->batchStorageLock($storageNumberList, $entry->warehouse_id);

            // 进行尝试占用的判断，查看这批上架是否符合规范
            WarehousesStorage::tryHoldJudge($shelvesData, $entry->warehouse_id);
//            $res = $entry->runCharge([$commodities, $containerStandard, $hasLiveUnloadingCharge, $shelvesData]);
            $res = $entry->runCharge([$containerStandard, $hasLiveUnloadingCharge, $shelvesData]);

            // 解除储位锁定
            $storageManager->batchStorageDeleteLock($storageNumberList, $entry->warehouse_id);
        } catch (\Exception $exception) {
            // 解除储位锁定
            $storageManager->batchStorageDeleteLock($storageNumberList, $entry->warehouse_id);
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
        $resultData = [
            'data' => [],
            'count' => 0,
        ];
        $requestData = $request->validated();
        // 针对传递的数据判断是否可以推荐储位
        if (empty($requestData['stocktakeId'])) {
            if (empty($requestData['count']) || empty($requestData['warehouseId']) || empty($requestData['barCode'])) {
                throw new \LogicException('关键参数缺失');
            }
        }
        $sourceType = WarehouseEntry::class;
        if (!empty($requestData['stocktakeId'])) {
            // 走从清点单来查询推荐信息
//            $idAndCount = $requestData['id_and_count'];
//            $warehouseId = $warehouseEntries->warehouse_id;
//            $warehouseArea = $request->input('warehouse_area', null);
//
//            // 根据本次清点的商品sku和数量计算可上架储位提示信息
//            foreach ($idAndCount as $commodityId => $count) {
//                $manager = new ShelvesManager($commodityId, $warehouseId, $count, $sourceType, $requestData['sourceId']);
//                $shelvesStorageInfo = $manager->shelvesStorageInfo();
//                $resultData[$commodityId] = $shelvesStorageInfo;
//            }
        } else {
            // 走单个商品推荐
            $warehouseId = $requestData['warehouseId'];
            $count = $requestData['count'];
            $commodity = Commodity::query()->where('barCode', $requestData['barCode'])->first();
            $sourceId = !empty($requestData['sourceId']) ? $requestData['sourceId'] : '';
            $manager = new ShelvesManager($commodity->id, $warehouseId, $count, $sourceType, $sourceId);
            $shelvesStorageInfo = $manager->shelvesStorageInfo();
            $resultData['data'][$commodity->id] = $shelvesStorageInfo;
            $resultData['count'] += 1;
        }
        return $this->response($resultData);
    }
}
