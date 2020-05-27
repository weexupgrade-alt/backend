<?php

namespace App\Http\Controllers;

use Illuminate\Foundation\Bus\DispatchesJobs;
use Illuminate\Routing\Controller as BaseController;
use Illuminate\Foundation\Validation\ValidatesRequests;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;

class Controller extends BaseController
{
    use AuthorizesRequests, DispatchesJobs, ValidatesRequests;

    protected function response($data = [], $msg = '操作成功', $code = 200)
    {
        if (method_exists($data, 'toArray')) {
            $data = $data->toArray();
        }

        return response()->json([
            'data' => empty($data) ? [] : $data,
            'message' => $msg,
            'code' => $code,
        ], $code, [], JSON_UNESCAPED_UNICODE);
    }
}
