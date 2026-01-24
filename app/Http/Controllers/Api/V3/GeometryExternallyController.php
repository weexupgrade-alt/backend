<?php

namespace App\Http\Controllers\Api\V3;

use App\Exceptions\LogicException;
use App\Helper;
use App\Http\Controllers\Api\V2\ApiController;
use App\Services\External\Geometry\GeometryService;
use Exception;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class GeometryExternallyController extends ApiController
{
    protected GeometryService $geometryService;

    /**
     * @throws LogicException
     */
    public function __construct($token = null)
    {
        // 避免路由扫描失败
        if (app()->runningInConsole() && $this->isRunningRouteList()) {
            return;
        }

        $authHeader = request()->header('token') ?? $token;
        $token = $authHeader ?? '';
        if (!$token) {
            throw new LogicException(Helper::trans('geometry-externally.construct.token-required'));
        }
        //看是否和config.services geometry['api_for_token']的arr重叠
        if (!in_array($token, config('services.geometry.api_for_token'))) {
            //抛异常
            throw new LogicException(Helper::trans('geometry-externally.construct.token-invalid'));
        }
        $this->geometryService = new GeometryService();
    }

    /**
     * 判断当前是否正在执行 route:list 命令
     */
    protected function isRunningRouteList(): bool
    {
        return isset($_SERVER['argv']) && in_array('route:list', $_SERVER['argv']);
    }


//    /**
//     * @deprecated
//     */
//    public function uploadGet(Request $request): JsonResponse
//    {
//        $params = request()->all();
//        $request->validate([
//            'barcode' => 'required|string',
//            'weight'  => 'required|numeric',
//            'length'  => 'required|integer',
//            'width'   => 'required|integer',
//            'height'  => 'required|integer',
//        ], [
//            'barcode.required' => 'barcode is required',
//            'barcode.string'   => 'barcode must be a string',
//            'weight.required'  => 'weight is required',
//            'weight.numeric'   => 'weight must be a number',
//            'length.required'  => 'length is required',
//            'length.integer'   => 'length must be an integer',
//            'width.required'   => 'width is required',
//            'width.integer'    => 'width must be an integer',
//            'height.required'  => 'height is required',
//            'height.integer'   => 'height must be an integer',
//        ]);
//        //日志记录请求体
//        Helper::writeLog('geometry-Externally-uploadGet', json_encode($params));
//
//        return response()->json([
//            'msg'          => 'success',
//            'success'      => true,
//            'route'        => 'A',
//            'totalCount'   => 10,
//            'currentCount' => 8,
//            'mainOrderNo'  => 'FBA000000001',
//        ]);
//    }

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
            'weight' => 'required|numeric|gt:0',
            'length' => 'required|numeric|gt:0',
            'width'  => 'required|numeric|gt:0',
            'height' => 'required|numeric|gt:0',
            'type'   => 'required|string',
        ]);
        try {
            if (!in_array($params['type'], config('services.geometry.api_for_type'))) {
                throw new LogicException(Helper::trans('geometry-externally.upload-post.type-invalid'));
            }
            // 根据type判断所需字段
            if ($params['type'] == 'updateCommodities') {
                $request->validate([
                    'barcode' => 'required|string',
                ]);
            } elseif ($params['type'] == 'scanOutboundOrder') {
                $formatedTrackings = [];
                $request->validate([
                    'tracking' => [
                        'required',
                        'string',
                        function ($attribute, $value, $fail) use (&$formatedTrackings) {
                            // 定义符合要求的规则
                            $result = false;
                            $formatedTrackings = Helper::formatTracking($value);
                            $result = $formatedTrackings['result'];

                            // 若所有条件都不匹配，则验证失败
                            if (!$result) {
                                throw new LogicException(Helper::trans('geometry-externally.upload-post.tracking-invalid'));
                            }
                        },
                    ],
                ]);

                $params = array_merge($params, [
                    'query1' => $formatedTrackings['originalTrackingNo'],
                    'query2' => $formatedTrackings['formatedTrackingNo'],
                    'query3' => $formatedTrackings['extra'] ?? '',
                ]);

                //$query1长度大于34的时候$query3必填
                if (strlen($params['query1']) >= 34 && strlen($params['query3']) < 1) {
                    throw new LogicException(Helper::trans('geometry-externally.upload-post.tracking-format-error'));
                }
            }
            //日志记录请求体
            Helper::writeLog('geometry-Externally-uploadPost', json_encode($params));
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
                throw new LogicException(Helper::trans('geometry-externally.upload-post.upload-failed'));
            }
        } catch (LogicException | Exception $e) {
            throw new LogicException(Helper::trans('exceptions.common.message', ['message' => $e->getMessage()]));
        }
    }

//    /**
//     * @deprecated
//     */
//    public function uploadImage(Request $request): JsonResponse
//    {
//        $params = request()->all();
//        $request->validate([
//            'barcode' => 'required|string',
//            'image'   => 'required|string',
//        ], [
//            'barcode.required' => 'barcode is required',
//            'barcode.string'   => 'barcode must be a string',
//            'image.required'   => 'image is required',
//            'image.string'     => 'image must be a string',
//        ]);
//        //日志记录请求体
//        Helper::writeLog('geometry-Externally-uploadImage', json_encode($params));
//        return response()->json([
//            'msg'     => '上传成功',
//            'success' => true,
//        ]);
//    }
}
