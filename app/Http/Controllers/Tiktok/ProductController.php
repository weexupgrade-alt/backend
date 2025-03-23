<?php

namespace App\Http\Controllers\Tiktok;

use App\Commodity;
use App\Http\Controllers\Traits\ResponseJSON;
use App\Models\Tiktok\ThirdPartyShopCommodityMap;
use App\Models\Tiktok\ThirdPartyShopInfo;
use App\Services\Notify\Feishu;
use App\Services\TikTok\Exceptions\TiktokException;
use App\Services\TikTok\Http\TikTokHttp;
use App\Services\TikTok\Logic\ShopTokenLogic;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Throwable;

class ProductController extends TiktokController
{
    use ResponseJSON;

    /**
     * 查询tiktok商品列表
     *
     * @param  Request  $request
     *
     * @return JsonResponse
     */
    public function productList(Request $request): JsonResponse
    {
        try {
            $thirdPartyId = $request->get('third_party_id');
            $shopInfo = ThirdPartyShopInfo::where('id', $thirdPartyId)->first();
            $nextPageToken = $request->get('next_page_token');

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
                'third_party_id'  => $thirdPartyId,
                'next_page_token' => $nextPageToken
            ];

            $productLists = TikTokHttp::sendRequest('search-products', $shopInfo, $queryData, $postData, $append, Feishu::LEVEL_ERROR);

            if ($productLists['success']) {
                return $this->response([
                    'data' => $productLists['data'] + ['third_party_id' => $thirdPartyId],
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
     * @desc 绑定商品sku
     * @param  Request  $request
     *
     * @return JsonResponse
     */
    public function bindProductSku(Request $request)
    {
        $thirdPartyId = $request->post('third_party_id');
        $thirdPartyProductId = $request->post('third_party_product_id');
        $thirdPartySkuId = $request->post('third_party_sku_id');
        $sellerSku = $request->post('seller_sku');
        $localSkuId = $request->post('local_sku_id');
        $localSellerSku = $request->post('local_seller_sku');
        // 校验下本地sku是否存在
        Commodity::where('id', $localSkuId)->firstOrFail();
        $thirdPartyShopCommodityMap = ThirdPartyShopCommodityMap::updateOrInsert([
            'third_party_sku_id' => $thirdPartySkuId,
        ], [
            'third_party_shop_info_id' => $thirdPartyId,
            'third_party_product_id'   => $thirdPartyProductId,
            'third_party_sku_id'       => $thirdPartySkuId,
            'third_party_seller_sku'   => $sellerSku,
            'local_sku_id'             => $localSkuId,
            'local_seller_sku'         => $localSellerSku
        ]);
        return $this->response();
    }
}
