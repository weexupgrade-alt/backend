<?php

namespace App\Http\Controllers\Tiktok;

use App\Http\Controllers\Traits\ResponseJSON;
use App\Http\Requests\Tiktok\BindWarehouseRequest;
use App\Http\Requests\Tiktok\TkWarehouseListRequest;
use App\Http\Requests\Tiktok\WarehouseMapRequest;
use App\Models\Tiktok\ThirdPartyShopInfo;
use App\Services\Business\ThirdpartyLogicServices\Service\TikTok\Exceptions\TiktokException;
use App\Services\Business\ThirdpartyLogicServices\Service\TikTok\Http\TikTokHttp;
use App\Services\Internal\Notify\Feishu;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;

class WarehouseController extends TiktokController
{
    use ResponseJSON;
    use TikTokHttp;


    /**
     * 获取仓库映射
     *
     * @param  WarehouseMapRequest  $request
     *
     * @return JsonResponse
     */
    public function warehouseMap(WarehouseMapRequest $request): JsonResponse
    {
        $shopId = $request->input('shop_id');
        $thirdPartyShopInfo = ThirdPartyShopInfo::where('shop_id', $shopId)
            ->where('user_id', Auth::id())
            ->first();

        if (!$thirdPartyShopInfo) {
            return response()->json(['message' => TiktokException::SHOP_NOT_EXIST['msg'], 'code' => TiktokException::SHOP_NOT_EXIST['code']], 422);
        }

        $warehouseMap = $thirdPartyShopInfo->tk_warehouse_map ?? [];

        return $this->response(['data' => $warehouseMap]);
    }


    /**
     * 绑定仓库
     *
     * @param  BindWarehouseRequest  $request
     *
     * @return JsonResponse
     */
    public function bindWarehouse(BindWarehouseRequest $request): JsonResponse
    {
        $shopId = $request->input('shop_id');
        $warehouseMap = $request->input('warehouse_map');
        $thirdPartyShopInfo = ThirdPartyShopInfo::where('shop_id', $shopId)
            ->where('user_id', Auth::id())
            ->first();

        if (!$thirdPartyShopInfo) {
            return response()->json(['message' => TiktokException::SHOP_NOT_EXIST['msg'], 'code' => TiktokException::SHOP_NOT_EXIST['code']], 422);
        }
        $chooseWarehouseList = array_values($warehouseMap);
        $allWarehouseList = config('tiktok.supported_warehouses');
        // 检查选择的仓库是不是在仓库列表中
        foreach ($chooseWarehouseList as $chooseWarehouse) {
            if (!in_array($chooseWarehouse, $allWarehouseList)) {
                return response()->json(['message' => TiktokException::NOT_IN_ALLOW_WAREHOUSE_LIST['msg'], 'code' => TiktokException::NOT_IN_ALLOW_WAREHOUSE_LIST['code']], 422);
            }
        }
        $thirdPartyShopInfo->tk_warehouse_map = $warehouseMap;
        $thirdPartyShopInfo->save();

        return $this->response();
    }


    /**
     * 获取仓库列表
     *
     * @param  TkWarehouseListRequest  $request
     *
     * @return JsonResponse
     */
    public function getTkWareHoseList(TkWarehouseListRequest $request): JsonResponse
    {
        $shopId = $request->input('shop_id');

        $shop = ThirdPartyShopInfo::where('shop_id', $shopId)
            ->where('user_id', Auth::id())
            ->first();

        if (!$shop) {
            return response()->json(['message' => TiktokException::SHOP_NOT_EXIST['msg'], 'code' => TiktokException::SHOP_NOT_EXIST['code']], 422);
        }

        $append = [
            'shop_id' => $shopId,
        ];

        $warehouseList = TikTokHttp::sendRequest('get-warehouse-list', $shop, [], [], $append, Feishu::LEVEL_ERROR);

        // 过滤一下只返回 SALES_WAREHOUSE 类型的仓库 不返回 RETURN_WAREHOUSE 退货仓库
        $saleWarehouseList = collect($warehouseList['data']['warehouses'] ?? [])->filter(fn ($item) => strtolower($item['type']) == strtolower('SALES_WAREHOUSE'))->values();

        return $this->response(['data' => $saleWarehouseList]);
    }
}
