<?php

namespace App\Http\Controllers\Api\V1;

use App\Exceptions\LogicException;
use App\Helper;
use App\Http\Controllers\Traits\TruckQueryOrderTrait;
use App\Models\TruckQueryOrder;
use Auth;
use Illuminate\Http\Request;

class TruckQueryOrderController extends ApiController
{
    use TruckQueryOrderTrait;

    public function __construct()
    {
        $this->isUser = true;
    }
    public function getUserId()
    {
        $user = Auth::user();
        if (empty($user) || !$user->can_use_truck_service) {
            throw new LogicException(Helper::trans('truck-service.not-enabled'));
        }
        return $user->id;
    }
    /**
     * @apiGroup 卡车服务
     * @apiName 获取询价单列表
     * @api {get} /api/v1/truck-service/queries 获取询价单列表
     *
     * @apiVersion 1.0.0
     *
     * @apiHeader {string} Authorization Bearer Token
     *
     * @apiParam {string="draft","quering","answered","used","outdated"} [status] 询价单状态(草稿/询价中/报价完成/已使用/已过期)
     * @apiParam {string{..16}} [query_sn] 询价单号
     * @apiParam {boolean} [live_or_drop] LiveOrDrop
     * @apiParam {date} [predicted_delivery_start] 预计到港时间
     * @apiParam {integer} [limit] 每页数量
     * @apiParam {integer} [page] 页数
     *
     * @apiSuccessExample {json}
     * {
     *     "data": [
     *          {
     *              "id": 472032948309331968,
     *              "querySN": "TQ81137230302006",
     *              "userId": 81137,
     *              "adminId": 382392882709008384,
     *              "country": "US",
     *              "state": "CO",
     *              "city": "Westminster",
     *              "zipcode": "80021",
     *              "address": "Test address",
     *              "containerStandard": "20GP",
     *              "warehouseId": null,
     *              "isDangerous": true,
     *              "liveOrDrop": "live",
     *              "status": "used",
     *              "weight": "1000.00",
     *              "drayage": "1000.00",
     *              "entryCount": 1,
     *              "predictedDeliveryStart": "2023-03-03T13:38:32.000000Z",
     *              "predictedDeliveryEnd": "2023-03-31T13:38:32.000000Z",
     *              "dock": "Custom dock",
     *              "validBefore": "2023-03-03T15:59:59.000000Z",
     *              "created_at": "2023-03-02T13:38:32.000000Z",
     *              "updated_at": "2023-03-02T13:40:00.000000Z",
     *              "client_remark": null,
     *              "host_remark": null,
     *              "standard_remark": null
     *          }
     *      ]
     *  }
     */
    public function index(Request $request)
    {
        try {
            $userId = $this->getUserId();
            $query = TruckQueryOrder::where('userId', $userId);
            $queryOrders = $this->buildQuery($query, $request)->paginate(request('limit'));
            return response()->json($queryOrders);
        } catch (LogicException $e) {
            return response()->json(['message' => $e->getMessage()], 400);
        }
    }

    /**
     *
     * @apiGroup 卡车服务
     * @apiName 创建询价单
     * @api {post} /api/v1/truck-service/queries 创建询价单
     *
     * @apiVersion 1.0.0
     *
     * @apiHeader {string} Authorization Bearer Token
     *
     * @apiBody {string{..30}} dock 提货码头
     * @apiBody {string{2}} country 收货国家
     * @apiBody {string{2}} state 收货州
     * @apiBody {string{..30}} city 收货城市
     * @apiBody {string{5-10}} zipcode 收货邮编
     * @apiBody {string{..255}} address 收货地址
     * @apiBody {string="20GP","40GP","40HQ","45HQ","Other"} container_standard 柜型
     * @apiBody {boolean} is_dangerous 是否危险品
     * @apiBody {boolean} live_or_drop LiveOrDrop
     * @apiBody {number{1000-30000}} weight 重量
     * @apiBody {integer{1-10000}} [entry_count] 货柜数
     * @apiBody {string{..1024}} [standard_remark] 柜型备注[柜型选Other必填]
     * @apiBody {date} [predicted_delivery_start] 预计到港时间[需晚于当前时间]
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
     */
    public function store(Request $request)
    {
        try {
            $userId = $this->getUserId();
            $data = [
                'dock' => TruckQueryOrder::matchPiers($request->input('dock')),
                'country' => $request->input('country'),
                'city' => $request->input('city'),
                'state' => $request->input('state'),
                'zipcode' => $request->input('zipcode'),
                'address' => $request->input('address'),
                'containerStandard' => $request->input('container_standard'),
                'isDangerous' => $request->input('is_dangerous'),
                'liveOrDrop' => $request->input('live_or_drop'),
                'weight' => $request->input('weight'),
                'entryCount' => $request->input('entry_count', 1),
                'warehouseId' => $request->input('warehouse_id'),
                'standard_remark' => $request->input('standard_remark'),
                'predictedDeliveryStart' => $request->input('predicted_delivery_start'),
                'predictedDeliveryEnd' => $request->input('predicted_delivery_end'),
            ];
            $vali = validator($data, TruckQueryOrder::$rules);
            if ($vali->fails()) {
                throw new LogicException(Helper::trans('exceptions.common.message', ['message' => $vali->errors()->first()]));
            }
            $order = new TruckQueryOrder($data);
            $order->userId = $userId;
            $order->fillDefault()->checkDate()->save();
            return response()->json($order);
        } catch (LogicException $e) {
            return response()->json(['message' => $e->getMessage()], 400);
        }
    }
    /**
     *
     * @apiGroup 卡车服务
     * @apiName 询价单提交询价
     * @api {post} /api/v1/truck-service/submit-query 询价单提交询价
     *
     * @apiVersion 1.0.0
     *
     * @apiHeader {string} Authorization Bearer Token
     *
     * @apiBody {integer} order_id 询价单ID,询价单号二选一
     * @apiBody {string} [query_sn] 询价单号,询价单ID二选一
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
    public function submit(Request $request)
    {
        // 提交询价单草稿
        try {
            $this->userId = $this->getUserId();
            $order = null;
            $valid = $request->validate([
                'order_id' => 'required_without:query_sn|numeric',
                'query_sn' => 'required_without:order_id|regex:/TQ8\d{11}/',
            ]);
            if (isset($valid['order_id'])) {
                $order = TruckQueryOrder::find($valid['order_id']);
            } elseif (isset($valid['query_sn'])) {
                $order = TruckQueryOrder::where('querySN', $valid['query_sn'])->first();
            }
            if (empty($order)) {
                throw new LogicException(Helper::trans('truck-query-order.submit.not-found'));
            }
            if ($order->status != TruckQueryOrder::STATE_DRAFT) {
                throw new LogicException(Helper::trans('truck-query-order.submit.already-submitted'));
            }
            $order->runEvent('query');
            return response()->json($order);
        } catch (LogicException $e) {
            return response()->json(['message' => $e->getMessage()], 400);
        }
    }
}
