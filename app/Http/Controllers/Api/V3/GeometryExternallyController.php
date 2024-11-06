<?php

namespace App\Http\Controllers\Api\V3;

use App\Exceptions\LogicException;
use App\Helper;
use App\Http\Controllers\Api\V2\ApiController;
use App\Services\GeometryExternally\GeometryService;
use Exception;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class GeometryExternallyController extends ApiController
{
    protected GeometryService $geometryService;

    /**
     * @throws LogicException
     */
    public function __construct()
    {
        $authHeader = request()->header('token');
        $token = $authHeader ?? '';
        if (!$token) {
            throw new LogicException('Token 必须填写');
        }
        //看是否和config.services geometry['api_for_token']的arr重叠
        if (!in_array($token, config('services.geometry.api_for_token'))) {
            //抛异常
            throw new LogicException('Token 无效');
        }
        $this->geometryService = new GeometryService();
    }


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
            'totalCount'   => 10,
            'currentCount' => 8,
            'mainOrderNo'  => 'FBA000000001',
        ]);
    }

    /**
     * User: Yan
     * DateTime: 2024/11/6
     * @param Request $request
     * @return JsonResponse
     * @throws LogicException
     * @throws Exception
     * 几何接口 测量业务
     */
    public function uploadPost(Request $request): JsonResponse
    {
        $params = request()->all();
        $request->validate([
            'weight' => 'required|numeric',
            'length' => 'required|integer',
            'width'  => 'required|integer',
            'height' => 'required|integer',
            'type'   => 'required|string',
        ], [
            'weight.required' => 'weight is required',
            'weight.numeric'  => 'weight must be a number',
            'length.required' => 'length is required',
            'length.integer'  => 'length must be an integer',
            'width.required'  => 'width is required',
            'width.integer'   => 'width must be an integer',
            'height.required' => 'height is required',
            'height.integer'  => 'height must be an integer',
            'type.required'   => 'type is required',
            'type.string'     => 'type must be a string',
        ]);
        try {
            if (!in_array($params['type'], config('services.geometry.api_for_type'))) {
                throw new LogicException('type 无效');
            }
            // 根据type判断所需字段
            if ($params['type'] == 'updateCommodities') {
                $request->validate([
                    'barcode' => 'required|string',
                ]);
            } elseif ($params['type'] == 'scanOutboundOrder') {
                $request->validate([
                    'tracking' => 'required|string',
                ]);
            }
            //日志记录请求体
            Helper::writeLog('geometry-Externally-uploadPost', json_encode($params, true));
            $res = $this->geometryService->uploadPost($params);
            if ($res) {
                return response()->json([
                    'msg'      => 'success',
                    'success'  => true,
                    'tracking' => $params['tracking'] ?? '',
                    'barcode'  => $params['barcode'] ?? '',
                    'type'     => $params['type'],
                ]);
            } else {
                throw new LogicException('上传失败');
            }
        } catch (LogicException $e) {
            throw new LogicException($e->getMessage());
        } catch (Exception $e) {
            throw new Exception($e->getMessage());
        }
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
            'msg'     => '上传成功',
            'success' => true,
        ]);
    }
}
