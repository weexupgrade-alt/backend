<?php

namespace App\Http\Controllers\Traits;

use App\Helper;

trait ResponseJSON
{
    protected function response($input = [], $msg = null, $code = 200)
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
        ], $code, [], JSON_UNESCAPED_UNICODE);
    }
}
