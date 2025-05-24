<?php

namespace App\Http\Controllers\Api\V3\Strategy\Strategies;

use App\Exceptions\ApiV3Exception;
use Illuminate\Support\Facades\Route;

class V3ApiERPMabangStrategy implements ModifyStrategy
{
    /**
     * 指定接口 限制
     * 出库单(三方直连)
     * api.v3.outbound-order.store
     * orderType = customer_label
     */
    protected array $disabledRoutesWithField = [
        'api.v3.outboundOrders.store' => [
            'orderType' => 'bill_to_third'
        ]
    ];
    /**
     * @throws \Exception
     * 马帮接口范围
     * 仓库接口
     * 产品接口
     * 库存接口
     * 入库单接口
     * 出库单（一件代发、平台自提、批量确认）
     * 物流渠道
     * 运费试算
     */
    public function modifyRequest(array $request): array
    {
        $routeName = Route::currentRouteName();

        // 如果是出库单接口 并且 orderType = bill_to_third 则不允许访问
        if (isset($this->disabledRoutesWithField[$routeName])) {
            foreach ($this->disabledRoutesWithField[$routeName] as $key => $value) {
                if (isset($request[$key]) && $request[$key] === $value) {
                    throw new ApiV3Exception('该接口暂未开放');
                }
            }
        }
        $urlKey = [
            'commercialInvoiceFileBase64',
            'customsFileBase64',
            'packingListFileBase64',
            'labelImageFileBase64',
            'packingSlipFileBase64'
        ];
        // 如果请求体参数中含有以上字段 并且 是 http 的 url 则下载下来 转为 base64 ，如果下载不下来则报错
        foreach ($urlKey as $key) {
            if (isset($request[$key]) && filter_var($request[$key], FILTER_VALIDATE_URL)) {
                $file = file_get_contents($request[$key]);
                if ($file === false) {
                    throw new \Exception('下载文件失败');
                }
                $request[$key] = base64_encode($file);
            }
        }
        return $request; // 默认不修改
    }

    public function modifyResponse($response)
    {
        return $response; // 默认不修改
    }
}
