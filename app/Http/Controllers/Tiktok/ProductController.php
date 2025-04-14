<?php

namespace App\Http\Controllers\Tiktok;

use App\Commodity;
use App\Http\Controllers\Traits\ResponseJSON;
use App\Http\Requests\Tiktok\BindListRequest;
use App\Http\Requests\Tiktok\BindProductSkuRequest;
use App\Http\Requests\Tiktok\ProductListRequest;
use App\Models\Tiktok\ThirdPartyShopCommodityMap;
use App\Models\Tiktok\ThirdPartyShopInfo;
use App\Services\Internal\Notify\Feishu;
use App\Services\Business\ThirdpartyLogicServices\TikTok\Exceptions\TiktokException;
use App\Services\Business\ThirdpartyLogicServices\TikTok\Http\TikTokHttp;
use App\Services\Business\ThirdpartyLogicServices\TikTok\Logic\ShopTokenLogic;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Throwable;

class ProductController extends TiktokController
{
    use ResponseJSON;

    /**
     * 查询tiktok店铺商品列表
     *
     * @param  ProductListRequest  $request
     *
     * @return JsonResponse
     */
    public function productList(ProductListRequest $request): JsonResponse
    {
        try {
            $shopId = $request->get('shop_id');
            $nextPageToken = $request->get('next_page_token');
            $shopInfo = ThirdPartyShopInfo::where('shop_id', $shopId)
                ->where('user_id', Auth::id())
                ->first();
            throw_if(!$shopInfo, TiktokException::SHOP_NOT_EXIST['msg'], TiktokException::SHOP_NOT_EXIST['code']);
            // 检查并且根据情况刷新token
            $checkToken = ShopTokenLogic::checkAndRefreshToken($shopInfo);
            if (!$checkToken['success']) {
                throw new TiktokException(TiktokException::TOKEN_EXPIRED['msg'] . ':' . $checkToken['msg'], TiktokException::TOKEN_EXPIRED['code']);
            }

            $queryData = [
                'page_size' => config('tiktok.common_url.search-products.page_size')
            ];
            if ($nextPageToken) {
                $queryData['page_token'] = $nextPageToken;
            }

            $postData = [
                'create_time_ge' => 0,
                'create_time_lt' => now()->timestamp,
                'status'         => config('tiktok.common_url.search-products.status')
            ];

            $append = [
                'shop_id'         => $shopId,
                'next_page_token' => $nextPageToken
            ];

            /** @psalm-suppress UndefinedClass */
            $productLists = TikTokHttp::sendRequest('search-products', $shopInfo, $queryData, $postData, $append, Feishu::LEVEL_ERROR);

            if ($productLists['success']) {
                return $this->response([
                    'data' => $productLists['data'] + ['shop_id' => $shopId],
                ]);
            } else {
                throw new TiktokException(TiktokException::SEARCH_PRODUCTS_FAIL['msg'] . ':' . $productLists['msg'], TiktokException::SEARCH_PRODUCTS_FAIL['code']);
            }
        } catch (Throwable $e) {
            return response()->json([
                'message' => $e->getMessage(),
                'code'    => $e->getCode(),
            ], 422);
        }
    }


    /**
     * @desc 绑定商货
     *
     * @param  BindProductSkuRequest  $request
     *
     * @return JsonResponse
     */
    public function bindProductSku(BindProductSkuRequest $request)
    {
        $shopId = $request->post('shop_id');
        $thirdPartyProductId = $request->post('third_party_product_id');
        $thirdPartySkuId = $request->post('third_party_sku_id');
        $thirdPartySellerSku = $request->post('third_party_seller_sku');
        $localSkuId = $request->post('local_sku_id');
        $localSellerSku = $request->post('local_seller_sku');
        $shopInfo = ThirdPartyShopInfo::where('shop_id', $shopId)
            ->where('user_id', Auth::id())
            ->first();
        if (!$shopInfo) {
            return response()->json(['message' => TiktokException::SHOP_NOT_EXIST['msg'], 'code' => TiktokException::SHOP_NOT_EXIST['code']], 422);
        }
        $thirdPartyId = $shopInfo->id;
        // 校验下本地sku是否存在
        $commodity = Commodity::where('id', $localSkuId)->where('user_id', Auth::id())->exists();
        if (!$commodity) {
            return response()->json(['message' => TiktokException::LOCAL_COMMODITY_NOT_EXIST['msg'], 'code' => TiktokException::LOCAL_COMMODITY_NOT_EXIST['code']], 422);
        }
        ThirdPartyShopCommodityMap::updateOrCreate([
            'third_party_sku_id'       => $thirdPartySkuId,
            'third_party_shop_info_id' => $thirdPartyId
        ], [
            'user_id'                  => Auth::id(),
            'third_party_shop_info_id' => $thirdPartyId,
            'third_party_product_id'   => $thirdPartyProductId,
            'third_party_sku_id'       => $thirdPartySkuId,
            'third_party_seller_sku'   => $thirdPartySellerSku,
            'local_sku_id'             => $localSkuId,
            'local_seller_sku'         => $localSellerSku,
            'platform'                 => 'TIKTOK'
        ]);

        return $this->response();
    }


    /**
     * @desc 获取已绑定商货列表
     *
     * @param  BindListRequest  $request
     *
     * @return JsonResponse
     */
    public function bindList(BindListRequest $request): JsonResponse
    {
        $shopId = $request->get('shop_id');
        $shopInfo = ThirdPartyShopInfo::where('shop_id', $shopId)
            ->where('user_id', Auth::id())
            ->first();
        if (!$shopInfo) {
            return response()->json(['message' => TiktokException::SHOP_NOT_EXIST['msg'], 'code' => TiktokException::SHOP_NOT_EXIST['code']], 422);
        }
        $bindList = $shopInfo->thirdPartyShopCommodityMap()->get();

        return $this->response(['data' => $bindList]);
    }
}
