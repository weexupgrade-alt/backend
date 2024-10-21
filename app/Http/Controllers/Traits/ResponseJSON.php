<?php

namespace App\Http\Controllers\Traits;

use App\OutboundOrder;
use Illuminate\Http\Request;

trait ResponseJSON
{
    protected function response($input = [], $msg = '操作成功', $code = 200)
    {
        // 好巧不巧，Outbound 启用了 meta 字段，用于存放 打水印之前的 label
        // 当 meta 不为 null 时，会导致输出响应时，只输出 meta 字段的东西
        // 所以这里如果是 OutboundOrder ，把 meta 置为 null
//        if ($input instanceof OutboundOrder && $input->isSmallOrder()) {
//            $input['meta'] = null;
//        }

        $data = $input;
        $meta = [];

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
        ], $code, [], JSON_UNESCAPED_UNICODE);
    }
}
