<?php

namespace App\Http\Controllers\Admin;

use App\Exceptions\LogicException;
use App\Helper;
use App\Http\Controllers\Traits\AdminWarehouseEntriesController;
use App\Http\Requests\Admin\WarehouseEntries\ShelvesStorageInfoRequest;
use App\Services\BackendTask\BTaskAdminWarehouseEntriesDelete;
use App\Services\Inventory\StorageManager\ShelvesManager;
use App\Services\WeChatService;
use App\WarehouseEntry;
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
        $commodities = $request->input('commodities');
        // 是否有当场卸柜费
        $hasLiveUnloadingCharge = $request->input('hasLiveUnloadingCharge', false);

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

        try {
            $res = $entry->runCharge([$commodities, $containerStandard, $hasLiveUnloadingCharge]);
        } catch (\Exception $exception) {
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
        $res   = WarehouseEntry::find($id);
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
     * @param int $id
     * @return JsonResponse
     * @throws LogicException
     */
    public function shelvesStorageInfo(ShelvesStorageInfoRequest $request, int $id)
    {
        $warehouseEntries = WarehouseEntry::query()->find($id);
        if (empty($warehouseEntries)) {
            throw new LogicException('此头程单不存在');
        }
        $resultData = [];
        $requestData = $request->validated();
        $idAndCount = $requestData['id_and_count'];
        $warehouseId = $warehouseEntries->warehouse_id;
        $warehouseArea = $request->input('warehouse_area', null);
        $sourceType = WarehouseEntry::class;

        // 根据本次清点的商品sku和数量计算可上架储位提示信息
        foreach ($idAndCount as $commodityId => $count) {
            $manager = new ShelvesManager($commodityId, $warehouseId, $count, $sourceType, $id, $warehouseArea);
            $shelvesStorageInfo = $manager->shelvesStorageInfo();
            $resultData[$commodityId] = $shelvesStorageInfo;
        }

        return $this->response($resultData);
    }
}
