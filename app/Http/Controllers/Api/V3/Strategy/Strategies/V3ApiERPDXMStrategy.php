<?php

namespace App\Http\Controllers\Api\V3\Strategy\Strategies;

class V3ApiERPDXMStrategy implements ModifyStrategy
{
    /**
     * @throws \Exception
     */
    public function modifyRequest(array $request): array
    {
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
