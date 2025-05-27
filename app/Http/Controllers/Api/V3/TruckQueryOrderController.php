<?php

namespace App\Http\Controllers\Api\V3;

use App\Exceptions\ApiV3Exception;
use App\Helper;
use App\Exceptions\LogicException;
use App\Http\Controllers\Traits\TruckQueryOrderTrait;
use App\Models\TruckQueryOrder;
use App\Services\Global\Validation\GeneralParameterValidation\GeneralParameterValidationParams;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class TruckQueryOrderController extends ApiController
{
    use TruckQueryOrderTrait;

    protected $userId;

    /**
     * @throws ApiV3Exception
     */
    public function getUserId()
    {
        $user = Auth::user();
        if (empty($user) || !$user->can_use_truck_service) {
            throw new ApiV3Exception(Helper::trans('v3.truck-query-order.get-user-id.not-opened'));
        }
        $validator = validator(
            request()->all(),
            array_merge(
                GeneralParameterValidationParams::validateErpName(),
                GeneralParameterValidationParams::validateLimit()
            ),
            array_merge(
                GeneralParameterValidationParams::validateErpNameMessage(),
                GeneralParameterValidationParams::validateLimitMessage()
            )
        );
        if ($validator->fails()) {
            throw new ApiV3Exception($validator->errors()->first());
        }
        return $user->id;
    }

    /**
     * @param Request $request
     * @return JsonResponse
     * @throws ApiV3Exception
     * 询价单列表
     *
     * @apiVersion 3.0.0
     *
     * @apiHeader {string} Authorization Bearer Token
     *
     * @apiParam {string="draft","quering","answered","used","outdated"} [status] 询价单状态(草稿/询价中/报价完成/已使用/已过期)
     * @apiParam {string{..16}} [querySn] 询价单号
     * @apiParam {boolean} [liveOrDrop] LiveOrDrop
     * @apiParam {date} [predictedDeliveryStart] 预计到港时间
     * @apiParam {integer} [limit] 每页数量
     * @apiParam {integer} [page] 页数
     *
     * @apiSuccessExample {json}
     *  {
     *      "data": [
     *           {
     *               "id": 472032948309331968,
     *               "querySN": "TQ81137230302006",
     *               "userId": 81137,
     *               "adminId": 382392882709008384,
     *               "country": "US",
     *               "state": "CO",
     *               "city": "Westminster",
     *               "zipcode": "80021",
     *               "address": "Test address",
     *               "containerStandard": "20GP",
     *               "warehouseId": null,
     *               "isDangerous": true,
     *               "liveOrDrop": "live",
     *               "status": "used",
     *               "weight": "1000.00",
     *               "drayage": "1000.00",
     *               "entryCount": 1,
     *               "predictedDeliveryStart": "2023-03-03T13:38:32.000000Z",
     *               "predictedDeliveryEnd": "2023-03-31T13:38:32.000000Z",
     *               "dock": "Custom dock",
     *               "validBefore": "2023-03-03T15:59:59.000000Z",
     *               "created_at": "2023-03-02T13:38:32.000000Z",
     *               "updated_at": "2023-03-02T13:40:00.000000Z",
     *               "client_remark": null,
     *               "host_remark": null,
     *               "standard_remark": null
     *           }
     *       ]
     *   }
     */
    public function index(Request $request)
    {
        try {
            $userId = $this->getUserId();
            $query = TruckQueryOrder::query()->where('userId', $userId);
            $queryOrders = $this->buildQuery($query, $request)->paginate(request('limit', 50));
            return $this->response($queryOrders);
        } catch (LogicException $e) {
            throw new ApiV3Exception($e->getMessage());
        }
    }

    /**
     *
     * @apiGroup 卡车平台
     * @apiName 创建询价单
     * @apiVersion 3.0.0
     *
     * @apiHeader {string} Authorization Bearer Token
     *
     * @apiBody {string{..30}} dock 提货码头
     * @apiBody {string{2}} country 收货国家
     * @apiBody {string{2}} state 收货州
     * @apiBody {string{..30}} city 收货城市
     * @apiBody {string{5-10}} zipcode 收货邮编
     * @apiBody {string{..255}} address 收货地址
     * @apiBody {string="20GP","40GP","40HQ","45HQ","Other"} containerStandard 柜型
     * @apiBody {boolean} isDangerous 是否危险品
     * @apiBody {boolean} liveOrDrop LiveOrDrop
     * @apiBody {number{1000-30000}} weight 重量
     * @apiBody {integer{1-10000}} [entryCount] 货柜数
     * @apiBody {string{..1024}} [standardRemark] 柜型备注[柜型选Other必填]
     * @apiBody {date} [predictedDeliveryStart] 预计到港时间[需晚于当前时间]
     *
     * @apiSuccessExample {json} Success-Response:
     * {
     *      "dock": "Los Angeles/Long Beach",
     *      "country": "US",
     *      "city": "Chicago",
     *      "state": "IL",
     *      "zipcode": "60632",
     *      "address": "4101 W42nd Pl",
     *      "containerStandard": "20GP",
     *      "isDangerous": false,
     *      "liveOrDrop": "live",
     *      "weight": 1000,
     *      "entryCount": 5,
     *      "warehouseId": null,
     *      "predictedDeliveryStart": "2023-03-04T13:30:28.000000Z",
     *      "predictedDeliveryEnd": "2023-04-01T13:30:28.000000Z",
     *      "userId": 81137,
     *      "querySN": "TQ81137230304001",
     *      "id": "472755691929604096",
     *      "status": "draft",
     *      "updated_at": "2023-03-04T13:30:28.000000Z",
     *      "created_at": "2023-03-04T13:30:28.000000Z"
     *  }
     * @throws LogicException
     */
    public function store(Request $request)
    {
        try {
            $userId = $this->getUserId();
            $data = [
                'dock'                   => TruckQueryOrder::matchPiers($request->input('dock')),
                'country'                => $request->input('country'),
                'city'                   => $request->input('city'),
                'state'                  => $request->input('state'),
                'zipcode'                => $request->input('zipcode'),
                'address'                => $request->input('address'),
                'containerStandard'      => $request->input('containerStandard'),
                'isDangerous'            => $request->input('isDangerous'),
                'liveOrDrop'             => $request->input('liveOrDrop'),
                'weight'                 => $request->input('weight'),
                'entryCount'             => $request->input('entryCount', 1),
                'warehouseId'            => $request->input('warehouseId'),
                'standard_remark'        => $request->input('standardRemark'),
                'predictedDeliveryStart' => $request->input('predictedDeliveryStart'),
                'predictedDeliveryEnd'   => $request->input('predictedDeliveryEnd'),
            ];
            $validatorError = validator($data, TruckQueryOrder::$rules);
            if ($validatorError->fails()) {
                throw new ApiV3Exception($validatorError->errors()->first());
            }
            $order = new TruckQueryOrder($data);
            $order->userId = $userId;
            $order->fillDefault()->checkDate()->save();
            return $this->response($order);
        } catch (LogicException | ApiV3Exception $e) {
            throw new ApiV3Exception($e->getMessage());
        }
    }

    /**
     *
     * @apiGroup 卡车服务
     * @apiName 询价单提交询价
     * @throws LogicException
     * @apiVersion 3.0.0
     *
     * @apiHeader {string} Authorization Bearer Token
     *
     * @apiSuccessExample {json} Success-Response:
     * {
     * {
     *      "id": 472755691929604096,
     *      "querySN": "TQ81137230304001",
     *      "userId": 81137,
     *      "adminId": null,
     *      "country": "US",
     *      "state": "IL",
     *      "city": "Chicago",
     *      "zipcode": "60632",
     *      "address": "4101 W42nd Pl",
     *      "containerStandard": "20GP",
     *      "warehouseId": null,
     *      "isDangerous": false,
     *      "liveOrDrop": "live",
     *      "status": "quering",
     *      "weight": "1000.00",
     *      "drayage": "0.00",
     *      "entryCount": 5,
     *      "predictedDeliveryStart": "2023-03-05T13:30:28.000000Z",
     *      "predictedDeliveryEnd": "2023-04-02T13:30:28.000000Z",
     *      "dock": "Los Angeles/Long Beach",
     *      "validBefore": null,
     *      "created_at": "2023-03-04T13:30:28.000000Z",
     *      "updated_at": "2023-03-04T13:36:11.000000Z",
     *      "client_remark": null,
     *      "host_remark": null,
     *      "standard_remark": null
     *  }
     */
    public function submit(string $querySnOrOrderId)
    {
        // 提交询价单草稿
        try {
            $this->getUserId();
            $order = TruckQueryOrder::query()
                ->where('querySN', $querySnOrOrderId)
                ->first();
            if (!$order && is_numeric($querySnOrOrderId)) {
                $order = TruckQueryOrder::query()
                    ->where('id', $querySnOrOrderId)
                    ->first();
            }
            if (!$order) {
                throw new ApiV3Exception(Helper::trans('v3.truck-query-order.submit.order-not-found'));
            }
            if ($order->status != TruckQueryOrder::STATE_DRAFT) {
                throw new ApiV3Exception(Helper::trans('v3.truck-query-order.submit.already-submitted'));
            }
            $order->runEvent('query');
            return $this->response($order);
        } catch (LogicException | ApiV3Exception $e) {
            throw new ApiV3Exception($e->getMessage());
        }
    }
}
