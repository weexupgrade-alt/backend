<?php

namespace App\Http\Controllers\Api\Temu;

use App\Commodity;
use App\Http\Requests\Temu\CommoditiesController\CommodityDetailRequest;
use App\Http\Requests\Temu\CommoditiesController\CommodityListRequest;
use App\Http\Requests\Temu\CommoditiesController\OutboundSkuInfoRequest;
use App\Http\Requests\Temu\CommoditiesController\SkuInfoListRequest;
use App\Models\TemuSkuMap;
use App\OrderItem;
use App\OutboundOrder;
use App\Services\Business\Notify\TemuNotify;
use App\Services\Business\ThirdpartyLogicServices\Service\Temu\Tools\TemuTools;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Throwable;

class CommoditiesController extends TemuController
{
    //        101:含有电池
    //        102:含有液体
    //        103:含有化学品

    public const HAS_BATTERY = 101;
    public const HAS_LIQUID = 102;
    public const HAS_CHEMICAL = 103;


    /**
     * @desc 2.3 商品查询（新）
     * bg.certified.warehouse.sku.infos.list.get
     *
     * @param  SkuInfoListRequest  $request
     *
     * @return array
     * @throws Throwable
     */
    public function skuInfoList(SkuInfoListRequest $request)
    {
        try {
            $pageSize = $request->json('pageSize', 200);
            $pageNum = $request->json('pageNo', 1);
            $updateTimeFrom = $request->json('updateTimeFrom') ? intval($request->json('updateTimeFrom') / 1000) : null;
            $updateTimeTo = $request->json('updateTimeTo') ? intval($request->json('updateTimeTo') / 1000) : null;
            $cwSkuCodeList = $request->json('cwSkuCodeList') ?? [];
            $userId = auth()->id();

            $cacheKeyTotalCount = "total_count_{$userId}_{$updateTimeFrom}_{$updateTimeTo}_" . implode('_', $cwSkuCodeList);
            $cacheKeyCommodities = "commodities_{$userId}_{$updateTimeFrom}_{$updateTimeTo}_{$pageNum}_{$pageSize}_" . implode('_', $cwSkuCodeList);

            // 查询商品总数
            $totalCount = Cache::remember($cacheKeyTotalCount, TemuTools::getConfigCacheTime(), function () use ($userId, $updateTimeFrom, $updateTimeTo, $cwSkuCodeList) {
                return Commodity::where('user_id', $userId)
                    ->withoutDisabled()
                    ->when($updateTimeFrom, fn ($query) => $query->where('updated_at', '>=', Carbon::createFromTimestamp($updateTimeFrom)))
                    ->when($updateTimeTo, fn ($query) => $query->where('updated_at', '<=', Carbon::createFromTimestamp($updateTimeTo)))
                    ->when($cwSkuCodeList, fn ($query) => $query->whereIn('SKU', $cwSkuCodeList))
                    ->count();
            });

            // 查询商品信息
            $commodities = Cache::remember($cacheKeyCommodities, TemuTools::getConfigCacheTime(), function () use ($userId, $updateTimeFrom, $updateTimeTo, $cwSkuCodeList, $pageNum, $pageSize) {
                return Commodity::where('user_id', $userId)
                    ->withoutDisabled()
                    ->when($updateTimeFrom, fn ($query) => $query->where('updated_at', '>=', Carbon::createFromTimestamp($updateTimeFrom)))
                    ->when($updateTimeTo, fn ($query) => $query->where('updated_at', '<=', Carbon::createFromTimestamp($updateTimeTo)))
                    ->when($cwSkuCodeList, fn ($query) => $query->whereIn('SKU', $cwSkuCodeList))
                    ->orderBy('id', 'desc')
                    ->forPage($pageNum, $pageSize)
                    ->get()
                    ->groupBy('SKU')
                    ->map(fn ($item) => [
                        'cwSkuCode' => $item->first()->SKU,
                        'cnName' => $item->first()->declareChineseName,
                        'name' => $item->first()->declareEnglishName,
                        'length' => $item->first()->length,
                        'width' => $item->first()->width,
                        'height' => $item->first()->height,
                        'weight' => $item->first()->weight,
                        'specialGoods' => $item->first()->hasBattery ? [self::HAS_BATTERY] : []
                    ])
                    ->values()
                    ->toArray();
            });

            $this->updateSkuMaps($userId, $commodities);

            return [
                'success' => true,
                'serverTime' => time(),
                'errorCode' => 0,
                'errorMsg' => '',
                'result' => [
                    'totalCount' => $totalCount,
                    'skuInfoList' => $commodities
                ]
            ];
        } catch (Throwable $e) {
            DB::rollBack();
            TemuNotify::responseError(self::COMMODITY_QUERY_FAILED_NEW['msg'] . ':' . $e->getMessage(), $e);
            return [
                'success' => false,
                'errorCode' => self::COMMODITY_QUERY_FAILED_NEW['code'],
                'errorMsg' => self::COMMODITY_QUERY_FAILED_NEW['msg'],
                'result' => [],
                'serverTime' => time()
            ];
        }
    }


    /**
     * @desc 2.1 商品查询（旧）
     * bg.certified.warehouse.sku.infos.get
     * 只查小包的商品信息
     *
     * @param  CommodityListRequest  $request
     *
     * @return array
     * @throws Throwable
     */
    public function commodityList(CommodityListRequest $request)
    {

        try {
            // sku列表
            $cwSkuCodeList = $request->json('cwSkuCodeList') ?? [];
            $userId = auth()->id();

            $cacheKeyCommodities = "commodities_{$userId}_" . implode('_', $cwSkuCodeList);
            // 查询商品信息
            $commodities = Cache::remember($cacheKeyCommodities, TemuTools::getConfigCacheTime(), function () use ($cwSkuCodeList, $userId) {
                return Commodity::whereIn('SKU', $cwSkuCodeList)
                    ->withoutDisabled()
                    ->where('user_id', $userId)
                    ->get()
                    ->groupBy('SKU')
                    ->map(fn ($item) => [
                        'cnName' => $item->first()->declareChineseName,
                        'cwSkuCode' => $item->first()->SKU,
                        'name' => $item->first()->declareEnglishName,
                        'length' => $item->first()->length,
                        'width' => $item->first()->width,
                        'height' => $item->first()->height,
                        'weight' => $item->first()->weight,
                        'specialGoods' => $item->first()->hasBattery ? [self::HAS_BATTERY] : []
                    ])
                    ->values()
                    ->toArray();
            });

            $this->updateSkuMaps($userId, $commodities);

            return [
                'success' => true,
                'errorCode' => 0,
                'errorMsg' => '',
                'result' => [
                    'skuInfoList' => $commodities
                ],
                'serverTime' => time()
            ];
        } catch (Throwable $e) {
            TemuNotify::responseError(self::COMMODITY_QUERY_FAILED['msg'] . ':' . $e->getMessage(), $e);
            DB::rollBack();
            return [
                'success' => false,
                'errorCode' => self::COMMODITY_QUERY_FAILED['code'],
                'errorMsg' => self::COMMODITY_QUERY_FAILED['msg'],
                'result' => [],
                'serverTime' => time()
            ];
        }
    }

    /**
     * @desc 2.4 商品详细信息查询
     * bg.certified.warehouse.sku.infos.details.get
     * 只查小包的商品信息
     *
     * @param  CommodityDetailRequest  $request
     *
     * @return array
     * @throws Throwable
     */
    public function commodityDetail(CommodityDetailRequest $request)
    {
        try {
            $pageSize = $request->json('pageSize', 200);
            $pageNum = $request->json('pageNo', 1);
            $updateTimeFrom = $request->json('updateTimeFrom') ? intval($request->json('updateTimeFrom') / 1000) : null;
            $updateTimeTo = $request->json('updateTimeTo') ? intval($request->json('updateTimeTo') / 1000) : null;
            $cwSkuCodeList = $request->json('cwSkuCodeList') ?? [];
            $userId = auth()->id();

            $cacheKeyTotalCount = "total_count_{$userId}_{$updateTimeFrom}_{$updateTimeTo}_" . implode('_', $cwSkuCodeList);
            $cacheKeyCommodities = "commodities_{$userId}_{$updateTimeFrom}_{$updateTimeTo}_{$pageNum}_{$pageSize}_" . implode('_', $cwSkuCodeList);

            // 查询商品总数
            $totalCount = Cache::remember($cacheKeyTotalCount, TemuTools::getConfigCacheTime(), function () use ($userId, $updateTimeFrom, $updateTimeTo, $cwSkuCodeList) {
                return Commodity::where('user_id', $userId)
                    ->withoutDisabled()
                    ->when($updateTimeFrom, fn ($query) => $query->where('updated_at', '>=', Carbon::createFromTimestamp($updateTimeFrom)))
                    ->when($updateTimeTo, fn ($query) => $query->where('updated_at', '<=', Carbon::createFromTimestamp($updateTimeTo)))
                    ->when($cwSkuCodeList, fn ($query) => $query->whereIn('SKU', $cwSkuCodeList))
                    ->count();
            });

            // 查询商品信息
            $commodities = Cache::remember($cacheKeyCommodities, TemuTools::getConfigCacheTime(), function () use ($userId, $updateTimeFrom, $updateTimeTo, $cwSkuCodeList, $pageNum, $pageSize) {
                return Commodity::where('user_id', $userId)
                    ->withoutDisabled()
                    ->when($updateTimeFrom, fn ($query) => $query->where('updated_at', '>=', Carbon::createFromTimestamp($updateTimeFrom)))
                    ->when($updateTimeTo, fn ($query) => $query->where('updated_at', '<=', Carbon::createFromTimestamp($updateTimeTo)))
                    ->when($cwSkuCodeList, fn ($query) => $query->whereIn('SKU', $cwSkuCodeList))
                    ->orderBy('id', 'desc')
                    ->forPage($pageNum, $pageSize)
                    ->get()
                    ->groupBy('SKU')
                    ->map(function ($item) {
                        $commodity = $item->first();
                        return [
                            'cwSkuCode' => $commodity->SKU,
                            'name' => $commodity->declareChineseName,
                            'enName' => $commodity->declareEnglishName,
                            'categories' => [
                                'cat1Name' => data_get($commodity->category(), 'chinese_name', ''),
                                'cat2Name' => '',
                                'cat3Name' => '',
                                'cat4Name' => '',
                                'cat5Name' => '',
                                'cat6Name' => '',
                                'cat7Name' => '',
                                'cat8Name' => '',
                                'cat9Name' => '',
                                'cat10Name' => '',
                            ],
                            'propertyList' => [
                                'propName' => '',
                                'propValue' => '',
                                'propUnit' => '',
                            ],
                            'sensitiveProperty' => [
                                'isSensitive' =>  $commodity->hasBattery ? 1 : 0 ,
                            ],
                            'barCodeList' => [
                                'code' => $commodity->SKU,
                                'codeType' => 1
                            ],
                            'outerPackage' => [
                                'packageShape' => 1,
                                'packageType' => 0
                            ],
                            'specProperty' => [
                                'length' => $commodity->length,
                                'width' => $commodity->width,
                                'height' => $commodity->height,
                                'weight' => $commodity->weight,
                                'color' => '',
                            ],
                            'salesLinkList' => [
                                'url' => '',
                                'platform' => 1
                            ],
                        ];
                    })
                    ->values()
                    ->toArray();
            });

            $this->updateSkuMaps($userId, $commodities);

            return [
                'success' => true,
                'serverTime' => time(),
                'errorCode' => 0,
                'errorMsg' => '',
                'result' => [
                    'totalCount' => $totalCount,
                    'skuInfoList' => $commodities
                ]
            ];
        } catch (Throwable $e) {
            DB::rollBack();
            TemuNotify::responseError(self::COMMODITY_QUERY_FAILED_NEW['msg'] . ':' . $e->getMessage(), $e);
            return [
                'success' => false,
                'errorCode' => self::COMMODITY_QUERY_FAILED_NEW['code'],
                'errorMsg' => self::COMMODITY_QUERY_FAILED_NEW['msg'],
                'result' => [],
                'serverTime' => time()
            ];
        }
    }

    /**
     * @desc 2.5 运单号关联商品信息查询
     * bg.certified.warehouse.outbound.sku.info.get
     * 只查小包的商品信息
     *
     * @param  OutboundSkuInfoRequest  $request
     *
     * @return array
     * @throws Throwable
     */
    public function outboundSkuInfo(OutboundSkuInfoRequest $request)
    {
        try {
            // tacking 运单号
            $trackingNumber = $request->json('trackingNumber');
            $userId = auth()->id();

            $cacheKeyCommodities = "commodities_outbound_sku_info_{$userId}_" . $trackingNumber;
            // 查询订单信息
            $skuInfo = Cache::remember($cacheKeyCommodities, TemuTools::getConfigCacheTime(), function () use ($trackingNumber, $userId) {
                $order = OutboundOrder::query()
                    ->with(['items.commodity'])
                    ->where('tracking_no', $trackingNumber)
                    ->where('user_id', $userId)
                    ->first();
                $returnData = [];
                if (!$order) {
                    return $returnData;
                }
                /** @var OrderItem $item */
                foreach ($order->items as $item) {
                    /** @var Commodity $commodity */
                    $commodity = $item->commodity;
                    if (isset($returnData[$commodity->SKU])) {
                        $returnData[$commodity->SKU]['shippedQuantity'] += $item->count;
                    } else {
                        $returnData[$commodity->SKU] = [
                            'cwSkuCode' => $commodity->SKU,
                            'length' => $commodity->length,
                            'width' => $commodity->width,
                            'height' => $commodity->height,
                            'weight' => $commodity->weight,
                            'shippedQuantity' => $item->count
                        ];
                    }
                }
                return array_values($returnData);
            });

            $this->updateSkuMaps($userId, $skuInfo);

            return [
                'success' => true,
                'errorCode' => 0,
                'errorMsg' => '',
                'result' => [
                    'skuInfoList' => $skuInfo
                ],
                'serverTime' => time()
            ];
        } catch (Throwable $e) {
            TemuNotify::responseError(self::COMMODITY_OUTBOUND_QUERY_FAILED['msg'] . ':' . $e->getMessage(), $e);
            DB::rollBack();
            return [
                'success' => false,
                'errorCode' => self::COMMODITY_OUTBOUND_QUERY_FAILED['code'],
                'errorMsg' => self::COMMODITY_OUTBOUND_QUERY_FAILED['msg'],
                'result' => [],
                'serverTime' => time()
            ];
        }
    }

    /**
     * @desc 更新 temu_sku_maps 映射表
     *
     * @param  int    $userId
     * @param  array  $commodities
     *
     * @return void
     * @throws Throwable
     */
    private function updateSkuMaps(int $userId, array $commodities): void
    {
        DB::beginTransaction();
        // 缓存旧的 SKU 列表
        $cacheKeyOldSkus = "old_skus_{$userId}";
        $oldSkus = Cache::remember($cacheKeyOldSkus, TemuTools::getConfigCacheTime(), function () use ($userId) {
            return TemuSkuMap::query()->where('user_id', $userId)->first()->skus ?? [];
        });
        $uniqueSkuCodeList = array_unique(array_merge($oldSkus, array_column($commodities, 'cwSkuCode')));

        // 比对是否需要更新
        if (array_diff($uniqueSkuCodeList, $oldSkus)) {
            TemuSkuMap::query()->where('user_id', $userId)->update(['skus' => array_values($uniqueSkuCodeList)]);
            Cache::put($cacheKeyOldSkus, $uniqueSkuCodeList, TemuTools::getConfigCacheTime());
        }
        DB::commit();
    }
}
