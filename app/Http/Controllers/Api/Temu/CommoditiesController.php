<?php

namespace App\Http\Controllers\Api\Temu;

use App\Commodity;
use App\Models\TemuSkuMap;
use App\Services\DataType\Scopes\DataTypeScope;
use Illuminate\Http\Request;

class CommoditiesController extends TemuController
{
    //        101:含有电池
    //        102:含有液体
    //        103:含有化学品
    const SPECIAL_GOODS = [
        101, 102, 103
    ];

    const HAS_BATTERY = 101;
    const HAS_LIQUID = 102;
    const HAS_CHEMICAL = 103;


    /**
     * 2.1 商品查询
     * @param Request $request
     * @return array
     */
    public function commodityList(Request $request)
    {
        // 用户token TODO: 后面修改成中间件
        $wAccessToken = $request->json('wAccessToken');

        // 货主code
        $cwCustomCode = $request->json('cwCustomCode');

        // sku列表
        $cwSkuCodeList = $request->json('cwSkuCodeList');

        $userId = auth()->id() ?? 80000; // TODO:测试需要改

        // 更新用户sku列表 TODO 建联的时候创建这个表的数据
        $temuSkuMap = TemuSkuMap::query()->where('user_id', $userId)->first();
        $oldSkus = $temuSkuMap->skus ?? [];
        $uniqueSkuCodeList = array_unique(array_merge($oldSkus, $cwSkuCodeList));
        TemuSkuMap::query()->where('user_id', $userId)->update(
            ['skus' => $uniqueSkuCodeList]
        );

        $commodities = Commodity::whereIn('SKU', $cwSkuCodeList)
            ->where('user_id', $userId)
            ->withoutGlobalScope(DataTypeScope::class)
            ->get()
            ->groupBy('SKU')
            ->map(fn($item) => [                // 一个SKU可能对应多个商品取小包产的商品信息 默认大宗小包商品信息一致
                'cnName' => $item->where('data_type', 'commodity')->first()->declareChineseName,
                'cwSkuCode' => $item->first()->SKU,
                'name' => $item->where('data_type', 'commodity')->first()->declareEnglishName,
                'specification ' => '',
//                'cwExtCodeList' => count($item) > 1 ? $item->pluck('barCode')->toArray() : [$item->first()->barCode],   // 非必传
                'length' => $item->where('data_type', 'commodity')->first()->length,
                'width ' => $item->where('data_type', 'commodity')->first()->width,
                'height ' => $item->where('data_type', 'commodity')->first()->height,
                'weight ' => $item->where('data_type', 'commodity')->first()->weight,
                'specialGoods' => $item->where('data_type', 'commodity')->first()->hasBattery ? [self::HAS_BATTERY] : []
            ])
            ->values()
            ->toArray();

        return [
            'success' => true,
            'serverTime' => time(),
            'errorCode' => 0,
            'result' => [
                'skuInfoList' => $commodities
            ]
        ];
    }
}
