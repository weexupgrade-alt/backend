<?php

namespace App\Http\Controllers\Traits;

use Illuminate\Http\Request;

trait ResponseJSON
{
    protected function response($input = [], $msg = '操作成功', $code = 200)
    {
        $data = [];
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

        if (method_exists($data, 'toArray')) {
            $data = $data->toArray();
        }

        return response()->json([
            'data' => $data,
            'meta' => $meta,
            'message' => $msg,
            'code' => $code,
        ], $code, [], JSON_UNESCAPED_UNICODE);
    }
}
