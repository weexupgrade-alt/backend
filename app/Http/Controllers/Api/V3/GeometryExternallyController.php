<?php

namespace App\Http\Controllers\Api\V3;

use App\Helper;
use App\Http\Controllers\Api\V2\ApiController;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

use function AlibabaCloud\Client\json;

class GeometryExternallyController extends ApiController
{
    public function uploadGet(Request $request): JsonResponse
    {
        $params = request()->all();
        $request->validate([
            'barcode' => 'required|string',
            'weight'  => 'required|numeric',
            'length'  => 'required|integer',
            'width'   => 'required|integer',
            'height'  => 'required|integer',
        ], [
            'barcode.required' => 'barcode is required',
            'barcode.string'   => 'barcode must be a string',
            'weight.required'  => 'weight is required',
            'weight.numeric'   => 'weight must be a number',
            'length.required'  => 'length is required',
            'length.integer'   => 'length must be an integer',
            'width.required'   => 'width is required',
            'width.integer'    => 'width must be an integer',
            'height.required'  => 'height is required',
            'height.integer'   => 'height must be an integer',
        ]);
        //日志记录请求体
        Helper::writeLog('geometry-Externally-uploadGet', json_encode($params, true));

        return response()->json([
            'msg'          => 'success',
            'success'      => true,
            'route'        => 'A',
            'totalCount'    => 10,
            'currentCount' => 8,
            'mainOrderNo'  => 'FBA000000001',
        ]);
    }

    public function uploadPost(Request $request): JsonResponse
    {
        $params = request()->all();
        $request->validate([
            'barcode' => 'required|string',
            'weight'  => 'required|numeric',
            'length'  => 'required|integer',
            'width'   => 'required|integer',
            'height'  => 'required|integer',
        ], [
            'barcode.required' => 'barcode is required',
            'barcode.string'   => 'barcode must be a string',
            'weight.required'  => 'weight is required',
            'weight.numeric'   => 'weight must be a number',
            'length.required'  => 'length is required',
            'length.integer'   => 'length must be an integer',
            'width.required'   => 'width is required',
            'width.integer'    => 'width must be an integer',
            'height.required'  => 'height is required',
            'height.integer'   => 'height must be an integer',
        ]);
        //日志记录请求体
        Helper::writeLog('geometry-Externally-uploadPost', json_encode($params, true));

        return response()->json([
            'msg'          => 'success',
            'success'      => true,
            'route'        => 'A',
            'totalCount'    => 10,
            'currentCount' => 8,
            'mainOrderNo'  => 'FBA000000001',
        ]);
    }

    public function uploadImage(Request $request): JsonResponse
    {
        $params = request()->all();
        $request->validate([
            'barcode' => 'required|string',
            'image'   => 'required|string',
        ], [
            'barcode.required' => 'barcode is required',
            'barcode.string'   => 'barcode must be a string',
            'image.required'   => 'image is required',
            'image.string'     => 'image must be a string',
        ]);
        //日志记录请求体
        Helper::writeLog('geometry-Externally-uploadImage', json_encode($params, true));
        return response()->json([
            'msg'          => '上传成功',
            'success'      => true,
        ]);
    }
}
