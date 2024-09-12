<?php

namespace App\Http\Controllers\Api\Temu;

use App\Commodity;
use App\Http\Requests\Temu\CommoditiesController\CommodityListRequest;
use App\Http\Requests\Temu\CommoditiesController\SkuInfoListRequest;
use App\Models\TemuSkuMap;
use App\Services\Notify\TemuNotify;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class CommoditiesController extends TemuController
{
    //        101:含有电池
    //        102:含有液体
    //        103:含有化学品

    public const HAS_BATTERY = 101;
    public const HAS_LIQUID = 102;
    public const HAS_CHEMICAL = 103;


    /**
     * 2.1 商品查询（新）
     * @param Request $request
     * @return array
     */
    public function skuInfoList(SkuInfoListRequest $request)
    {
        try {
            $pageSize = $request->json('pageSize', 200);
            $pageNum = $request->json('pageNum', 1);
            $updateTimeFrom = $request->json('updateTimeFrom', null);
            $updateTimeTo = $request->json('updateTimeTo', null);
            $cwSkuCodeList = $request->json('cwSkuCodeList', null);
            $userId = auth()->id();

            // 毫秒时间戳转秒
            $updateTimeFrom = $updateTimeFrom ? intval($updateTimeFrom / 1000) : null;
            $updateTimeTo = $updateTimeTo ? intval($updateTimeTo / 1000) : null;

            $commodities = Commodity::where('user_id', $userId)
//                ->withoutGlobalScope(DataTypeScope::class)
                ->when(
                    $updateTimeFrom,
                    fn ($query) => $query->where('updated_at', '>=', Carbon::createFromTimestamp($updateTimeFrom))
                )
                ->when(
                    $updateTimeTo,
                    fn ($query) => $query->where('updated_at', '<=', Carbon::createFromTimestamp($updateTimeTo))
                )
                ->when(
                    $cwSkuCodeList,
                    fn ($query) => $query->whereIn('SKU', $cwSkuCodeList)
                )
                ->orderBy('id', 'desc')
                ->forPage($pageNum, $pageSize)
                ->get()
                ->groupBy('SKU')
                ->map(fn ($item) => [
                    'cwSkuCode' => $item->first()->SKU,
                    'cnName' => $item->first()->declareChineseName,
                    'name' => $item->first()->declareEnglishName,
//                'specification ' => '',
//                'cwExtCodeList' => count($item) > 1 ? $item->pluck('barCode')->toArray() : [$item->first()->barCode],   // 非必传
                    'length' => $item->first()->length,
                    'width ' => $item->first()->width,
                    'height ' => $item->first()->height,
                    'weight ' => $item->first()->weight,
                    'specialGoods' => $item->first()->hasBattery ? [self::HAS_BATTERY] : []
                ])
                ->values()
                ->toArray();

            DB::beginTransaction();
            // 更新用户sku列表
            $oldSkus = TemuSkuMap::query()->where('user_id', $userId)->first()->skus ?? [];
            $uniqueSkuCodeList = array_unique(array_merge($oldSkus, array_column($commodities, 'cwSkuCode')));
            TemuSkuMap::query()->where('user_id', $userId)->update(
                ['skus' => $uniqueSkuCodeList]
            );
            DB::commit();

            return [
                'success' => true,
                'serverTime' => time(),
                'errorCode' => 0,
                'errorMsg' => '',
                'result' => [
                    'skuInfoList' => $commodities
                ]
            ];
        } catch (\Exception $e) {
            DB::rollBack();
            TemuNotify::responseError(self::COMMODITY_QUERY_FAILED_NEW['msg'] . ':' . $e->getMessage());
            return [
                'success' => false,
                'errorCode' => self::COMMODITY_QUERY_FAILED_NEW['code'],
                'errorMsg' => self::COMMODITY_QUERY_FAILED_NEW['msg'],
                'result' => [],
                'serverTime' => time(),
            ];
        }
    }


    /**
     * 2.2 商品查询（旧）
     * 只查小包的商品信息
     * @param Request $request
     * @return array
     */
    public function commodityList(CommodityListRequest $request)
    {

        try {
            DB::beginTransaction();
            // sku列表
            $cwSkuCodeList = $request->json('cwSkuCodeList');
            $userId = auth()->id();
            $commodities = Commodity::whereIn('SKU', $cwSkuCodeList)
                ->where('user_id', $userId)
//            ->withoutGlobalScope(DataTypeScope::class)
                ->get()
                ->groupBy('SKU')
                ->map(fn ($item) => [
                    'cnName' => $item->first()->declareChineseName,
                    'cwSkuCode' => $item->first()->SKU,
                    'name' => $item->first()->declareEnglishName,
//                'specification ' => '',
//                'cwExtCodeList' => count($item) > 1 ? $item->pluck('barCode')->toArray() : [$item->first()->barCode],   // 非必传
                    'length' => $item->first()->length,
                    'width ' => $item->first()->width,
                    'height ' => $item->first()->height,
                    'weight ' => $item->first()->weight,
                    'specialGoods' => $item->first()->hasBattery ? [self::HAS_BATTERY] : []
                ])
                ->values()
                ->toArray();

            // 更新用户sku列表
            $oldSkus = TemuSkuMap::query()->where('user_id', $userId)->first()->skus ?? [];
            $uniqueSkuCodeList = array_unique(array_merge($oldSkus, array_column($commodities, 'cwSkuCode')));
            TemuSkuMap::query()->where('user_id', $userId)->update(
                ['skus' => $uniqueSkuCodeList]
            );

            DB::commit();
            return [
                'success' => true,
                'errorCode' => 0,
                'errorMsg' => '',
                'result' => [
                    'skuInfoList' => $commodities
                ],
                'serverTime' => time()
            ];
        } catch (\Exception $e) {
            TemuNotify::responseError(self::COMMODITY_QUERY_FAILED['msg'] . ':' . $e->getMessage());
            DB::rollBack();
            return [
                'success' => false,
                'errorCode' => self::COMMODITY_QUERY_FAILED['code'],
                'errorMsg' => self::COMMODITY_QUERY_FAILED['msg'],
                'result' => [],
                'serverTime' => time(),
            ];
        }
    }
}
