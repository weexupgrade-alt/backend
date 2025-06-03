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
                $request->validate([
                    'tracking' => [
                        'required',
                        'string',
                        function ($attribute, $value, $fail) {
                            // 定义符合要求的规则
                            $valid = false;
                            // 1. 以 "PAGM" 开头
                            if (str_starts_with($value, 'PAGM')) {
                                $valid = true;
                            }
                            // 2. 以 "1Z" 开头 且长度18位
                            if (str_starts_with($value, '1Z') && strlen($value) === 18) {
                                $valid = true;
                            }
                            // 3. 以 "420" 开头 且长度30位 | 34位 z
                            if (str_starts_with($value, '420') && (strlen($value) === 30 || strlen($value) === 34)) {
                                $valid = true;
                            }
                            // 4. 仅包含数字 且长度34位
                            if (ctype_digit($value) && strlen($value) === 34) {
                                $valid = true;
                            }
                            // 5. 仅包含数字 且长度22位
                            if (ctype_digit($value) && strlen($value) === 22) {
                                $valid = true;
                            }
                            // 6. 仅包含数字 且长度12位
                            if (ctype_digit($value) && strlen($value) === 12) {
                                $valid = true;
                            }
                            // 7. 支持O 开头的订单号
                            if (str_starts_with($value, 'O')) {
                                $valid = true;
                            }
                            // 若所有条件都不匹配，则验证失败
                            if (!$valid) {
                                throw new LogicException(Helper::trans('geometry-externally.upload-post.tracking-invalid'));
                            }
                        },
                    ],
                ]);
                $params = array_merge($params, $this->processTracking($params['tracking']));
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


    /**
     * @param $tracking
     * @return array
     * 处理截断 tracking 字符串
     */
    public function processTracking($tracking)
    {
        // query1: 原文输出
        $query1 = $tracking;

        // query2: 处理 USPS、FedEx 规则
        $query2 = $tracking;
        if (str_starts_with($tracking, '420') && strlen($tracking) === 30) {
            $query2 = substr($tracking, -22);  // 截取后 22 位
        } elseif (str_starts_with($tracking, '420') && strlen($tracking) === 34) {
            $query2 = substr($tracking, -26);  // 截取后 26 位
        } elseif (ctype_digit($tracking) && strlen($tracking) === 34) {
            $query2 = substr($tracking, -12);  // 截取后 12 位
        } elseif (ctype_digit($tracking) && strlen($tracking) === 22) {
            $query2 = substr($tracking, -15);  // 截取后 15 位
        }

        // query3: 处理 34 位 Tracking 规则
        $query3 = $tracking;
        if (str_starts_with($tracking, '420') && strlen($tracking) === 34) {
            $query3 = substr($tracking, -22);
        } elseif (ctype_digit($tracking) && strlen($tracking) === 34) {
            // 从第 12 位到第 24 位（不包含 24 位）
            $query3 = substr($tracking, 11, 12);
        }

        return [
            'query1' => $query1,
            'query2' => $query2,
            'query3' => $query3,
        ];
    }
}
