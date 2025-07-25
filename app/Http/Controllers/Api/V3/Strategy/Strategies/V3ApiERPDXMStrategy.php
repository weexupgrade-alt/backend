<?php

namespace App\Http\Controllers\Api\V3\Strategy\Strategies;

use App\Exceptions\ApiV3Exception;
use App\Helper;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Route;

class V3ApiERPDXMStrategy implements ModifyStrategy
{
    /**
     * 不允许访问的路由名称列表
     */
    protected array $disabledRoutes = [
        // 入库单
        'api.v3.inbound-order.store',
        'api.v3.inbound-order.show',
        'api.v3.inbound-order.index',
        'api.v3.inbound-order.update',
        'api.v3.inbound-order.destroy',
        // 产品
        'api.v3.commodities.index',
        'api.v3.commodities.show',
        // 运费计算
        'api.v3.shipping-channels.charge-calculate'
    ];
    /**
     * 指定接口 限制
     * 出库单(三方上传)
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
     * 店小秘接口范围
     * 仓库接口
     * 库存接口
     * 出库单（一件代发、平台自提、批量确认）
     * 物流渠道
 */
    public function modifyRequest(array $request): array
    {
        $routeName = Route::currentRouteName();

        if (
            in_array($routeName, $this->disabledRoutes, true) &&
            App::environment() != 'develop'
        ) {
            throw new ApiV3Exception(Helper::trans('v3.not-open'));
        }
        // 如果是出库单接口 并且 orderType = bill_to_third 则不允许访问
        if (
            isset($this->disabledRoutesWithField[$routeName])
            &&
            App::environment() != 'develop'
        ) {
            foreach ($this->disabledRoutesWithField[$routeName] as $key => $value) {
                if (isset($request[$key]) && $request[$key] === $value) {
                    throw new ApiV3Exception(Helper::trans('v3.not-open'));
                }
            }
        }
        $urlKey = [
            'commercialInvoiceFileBase64',
            'customsFileBase64',
            'packingListFileBase64',
            'labelImageFileBase64',
            'packingSlipFileBase64',
            'invoiceFileBase64',
            'otherFileBase64'
        ];
        // 如果请求体参数中含有以上字段 并且 是 http 的 url 则下载下来 转为 base64 ，如果下载不下来则报错
        foreach ($urlKey as $key) {
            if (isset($request[$key]) && filter_var($request[$key], FILTER_VALIDATE_URL)) {
                $file = file_get_contents($request[$key]);
                if ($file === false) {
                    throw new \Exception(Helper::trans('v3.download-file-failed'));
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
