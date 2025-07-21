<?php

namespace App\Http\Controllers\Traits;

use App\Helper;

trait ResponseJSON
{
    // 无效的 Token 或 未签名 返回标识
    protected $responseHeadersSignatureMissing = [
        "X-Firewall-User-ID"           => "anonymous",// 用户 ID，若无为 "anonymous"
        "X-Firewall-Reason"            => 'SignatureMissing'//具体异常类型 - 无效的 Token 或 未签名
    ];

    protected function response($input = [], $msg = null, $code = 200, $headers = [])
    {
        $data = $input;
        $meta = [];

        if ($msg === null) {
            $msg = Helper::trans('response-json.default.success');
        }

        // 未指定data与meta 则input即data
        if (!isset($input['data']) && !isset($input['meta'])) {
            $data = empty($input) ? [] : $input;
        }

        // 指定data 则使用指定data
        if (isset($input['data'])) {
            $data = $input['data'];
        }

        // 指定meta 则使用指定meta
        if (isset($input['meta'])) {
            $meta = $input['meta'];
        }

        return response()->json([
            'data' => $data,
            'meta' => $meta,
            'message' => $msg,
            'code' => $code,
        ], $code, [], JSON_UNESCAPED_UNICODE)->withHeaders($headers);
    }
}
