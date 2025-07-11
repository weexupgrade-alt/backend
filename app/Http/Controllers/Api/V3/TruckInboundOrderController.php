<?php

namespace App\Http\Controllers\Api\V3;

use App\Exceptions\ApiV3Exception;
use App\Helper;
use App\Exceptions\LogicException;
use App\Http\Controllers\Traits\TruckInboundOrderTrait;
use App\Models\TruckInboundOrder;
use App\Services\Global\Validation\GeneralParameterValidation\GeneralParameterValidationParams;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

class TruckInboundOrderController extends ApiController
{
    use TruckInboundOrderTrait;

    protected $userId;

    /**
     * @throws ApiV3Exception
     */
    public function getUserId()
    {
        $user = Auth::user();
        if (empty($user) || !$user->can_use_truck_service) {
            throw new ApiV3Exception(Helper::trans('v3.truck-inbound-order.get-user-id.not-enabled'));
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
     * @throws ApiV3Exception
     */
    public function getPostOrder(string $inboundSnOrOrderId)
    {
        $userId = $this->getUserId();
        $order = TruckInboundOrder::query()->where('inbound_sn', $inboundSnOrOrderId)
                    ->orWhere('id', $inboundSnOrOrderId)->first();
        if (empty($order)) {
            throw new ApiV3Exception(Helper::trans('v3.truck-inbound-order.get-post-order.not-found'));
        }
        if ($order->user_id !== $userId) {
            throw new ApiV3Exception(Helper::trans('v3.truck-inbound-order.get-post-order.no-permission'));
        }
        return $order;
    }

    /**
     * @apiGroup 卡车服务
     * @apiName 获取库内操作单列表
     * @throws LogicException|ApiV3Exception
     *
     * @apiVersion 3.0.0
     *
     * @apiHeader {string} Authorization Bearer Token
     *
     * @apiParam {string="draft","submitted","processing","finished","uncharged"} [state] 库内操作单状态(草稿/已提交/处理中/已完成/未扣费)
     * @apiParam {string="express","partly","full"} [inboundType] 来货方式(快递/散卡/整柜)
     * @apiParam {string{..16}} [inboundSn] 库内操作单号
     * @apiParam {string{..11}} [containerNumber] 柜号
     * @apiParam {integer} [warehouseId] 仓库ID
     * @apiParam {string{..30}} [shippingMark] 外箱唛 [字母数字]
     * @apiParam {integer} [limit] 每页数量
     * @apiParam {integer} [page] 页数
     *
     * @apiSuccessExample {json} Success-Response:
     * {
     *      "data": [
     *          {
     *              "id": 471992578145914880,
     *              "inbound_sn": "TI81137230302005",
     *              "state": "finished",
     *              "inbound_type": "full",
     *              "container_number": "QWEQ3112451",
     *              "container_standard": null,
     *              "user_id": 81137,
     *              "warehouse_id": 2,
     *              "plan_shipping_time": "2023-03-02T16:00:00.000000Z",
     *              "actual_shipping_time": "2023-03-02T17:00:00.000000Z",
     *              "finish_time": null,
     *              "created_at": "2023-03-02T10:58:07.000000Z",
     *              "updated_at": "2023-03-02T11:02:39.000000Z",
     *              "tracking_number": "QWEQ3112451",
     *              "outbound_orders": [
     *                  {
     *                      "id": 471992578305298432,
     *                      "outbound_sn": "TO81137230302006",
     *                      "inbound_id": 471992578145914880,
     *                      "state": "finished",
     *                      "outbound_type": "truck",
     *                      "outbound_dest": "amazon",
     *                      "container_number": "QWEQ3112451",
     *                      "shipping_mark": "SFSA1231",
     *                      "shipment_id": "FBA123151112",
     *                      "is_custom": false,
     *                      "warehouse_code": "BHI1",
     *                      "amazon_ref": "OID93AS2",
     *                      "tracking_number": null,
     *                      "zipto_ref": null,
     *                      "count": 100,
     *                      "volume": "10.00",
     *                      "actual_weight": "100.00",
     *                      "remark": null,
     *                      "charge_details": null,
     *                      "user_id": 81137,
     *                      "warehouse_id": 2,
     *                      "pallet_count": 10,
     *                      "pallet_size": "48,40,12",
     *                      "cargo_receipt": null,
     *                      "proof_of_delivery": [
     *                          "proof_of_delivery/2023/03/135F15344-25-e739a977.jpg"
     *                      ],
     *                      "plan_fba_time": "2023-03-03T03:00:00.000000Z",
     *                      "actual_fba_time": "2023-03-03T04:00:00.000000Z",
     *                      "pallet_time": "2023-03-03T02:00:00.000000Z",
     *                      "ready_time": "2023-03-02T11:01:24.000000Z",
     *                      "shipping_time": null,
     *                      "pickup_time": "2023-03-02T11:02:39.000000Z",
     *                      "created_at": "2023-03-02T10:58:07.000000Z",
     *                      "updated_at": "2023-03-02T11:02:39.000000Z",
     *                      "pallet_size_l": 48,
     *                      "pallet_size_w": 40,
     *                      "pallet_size_h": 12
     *                  }
     *              ]
     *          }
     *      ]
     *  }
     */
    public function index(Request $request)
    {
        try {
            $this->getUserId();
            $query = TruckInboundOrder::query();
            $res = $this->buildQuery($query, $request)->paginate(request('limit', 50));
            return $this->response($res);
        } catch (LogicException | ApiV3Exception $e) {
            throw new ApiV3Exception($e->getMessage());
        }
    }

    /**
     * @apiGroup 卡车服务
     * @apiName 获取库内操作单详情
     * @throws ApiV3Exception
     *
     * @apiVersion 3.0.0
     *
     * @apiHeader {string} Authorization Bearer Token
     *
     * @apiParam {string} id 库内操作单ID
     *
     * @apiSuccessExample {json} Success-Response:
     * {
     *      "id": 471992578145914880,
     *      "inbound_sn": "TI81137230302005",
     *      "state": "finished",
     *      "inbound_type": "full",
     *      "container_number": "QWEQ3112451",
     *      "container_standard": null,
     *      "user_id": 81137,
     *      "warehouse_id": 2,
     *      "plan_shipping_time": "2023-03-02T16:00:00.000000Z",
     *      "actual_shipping_time": "2023-03-02T17:00:00.000000Z",
     *      "finish_time": null,
     *      "created_at": "2023-03-02T10:58:07.000000Z",
     *      "updated_at": "2023-03-02T11:02:39.000000Z",
     *      "tracking_number": "QWEQ3112451",
     *      "outbound_orders": [
     *          {
     *              "id": 471992578233995264,
     *              "outbound_sn": "TO81137230302005",
     *              "inbound_id": 471992578145914880,
     *              "state": "finished",
     *              "outbound_type": "express",
     *              "outbound_dest": "private",
     *              "container_number": "QWEQ3112451",
     *              "shipping_mark": "KLJDF92342SD",
     *              "shipment_id": null,
     *              "is_custom": false,
     *              "warehouse_code": null,
     *              "amazon_ref": null,
     *              "tracking_number": "OISDF90234234",
     *              "zipto_ref": null,
     *              "count": 100,
     *              "volume": "100.00",
     *              "actual_weight": "100.00",
     *              "remark": null,
     *              "charge_details": null,
     *              "user_id": 81137,
     *              "warehouse_id": 2,
     *              "pallet_count": null,
     *              "pallet_size": null,
     *              "cargo_receipt": null,
     *              "proof_of_delivery": null,
     *              "plan_fba_time": null,
     *              "actual_fba_time": null,
     *              "pallet_time": null,
     *              "ready_time": "2023-03-02T10:59:32.000000Z",
     *              "shipping_time": "2023-03-02T11:00:23.000000Z",
     *              "pickup_time": null,
     *              "created_at": "2023-03-02T10:58:07.000000Z",
     *              "updated_at": "2023-03-02T11:00:23.000000Z",
     *              "pallet_size_l": 48,
     *              "pallet_size_w": 40,
     *              "pallet_size_h": 0
     *          }
     *      ]
     *  }
     */
    public function show($id)
    {
        try {
            $this->getUserId();
            $order = $this->getOrder($id);
            $order->outboundOrders;  /** @phpstan-ignore-line */
            return $this->response($order);
        } catch (LogicException $e) {
            throw new ApiV3Exception($e->getMessage());
        }
    }

    /**
     * @apiGroup 卡车服务
     * @apiName 创建库内操作单
     *
     * @apiVersion 3.0.0
     *
     * @apiHeader {string} Authorization Bearer Token
     *
     * @apiBody {string="express","partly","full"} inboundType 来货方式(快递/散卡/整柜)
     * @apiBody {string} containerNumber 柜号 [4位字母+7位数字,来货方选快递/散卡可不填]
     * @apiBody {integer} warehouseId 仓库ID
     * @apiBody {object[]} outboundOrders 操作条目
     * @apiBody {string="express","truck","hold"} outboundOrders.0.outboundType 派送类型(快递/卡派/暂存)
     * @apiBody {string{..30}} outboundOrders.0.shippingMark 外箱唛 [字母数字]
     * @apiBody {boolean} outboundOrders.0.isCustom 是否自提
     * @apiBody {integer{1-10000}} outboundOrders.0.count 件数
     * @apiBody {number{0.01-10000}} outboundOrders.0.volume 体积
     * @apiBody {number{0.01-10000}} outboundOrders.0.actualWeight 实重
     * @apiBody {string{2}} outboundOrders.0.country 收货国家
     * @apiBody {string{2}} outboundOrders.0.state 收货州
     * @apiBody {string{..30}} outboundOrders.0.city 收货城市
     * @apiBody {string{..255}} outboundOrders.0.street1 收货地址1
     * @apiBody {string{..255}} [outboundOrders.0.street2] 收货地址2
     * @apiBody {string{5..10}} outboundOrders.0.postalCode 邮编
     * @apiBody {string{..15}} outboundOrders.0.phone 电话(电话邮箱必须填一个)
     * @apiBody {string} [outboundOrders.0.email] 邮箱(电话邮箱必须填一个)
     * @apiBody {string{..12}} [outboundOrders.0.shipmentId] Amazon FBA 参考号 [FBA+9位字母数字]
     * @apiBody {string{..8}} [outboundOrders.0.amazonRef] Amazon FBA PO号 [字母数字]
     * @apiBody {string{4}} [outboundOrders.0.warehouseCode] Amazon仓库编码 [字母数字]
     * @apiBody {string{..1024}} [outboundOrders.0.trackingNumber] 快递单号 [字母数字]
     * @apiBody {string{16,17}} [outboundOrders.0.ziptoRef] 至美通头程号 [(BA/A)开头,15位数字]
     * @apiBody {string{..1024}} [outboundOrders.0.remark] 备注
     *
     * @apiSuccessExample {json} Success-Response:
     * {
     *      "inbound_type": "express",
     *      "container_number": "LYRS224941912",
     *      "warehouse_id": 1,
     *      "user_id": 80000,
     *      "id": "473512214150647808",
     *      "state": "draft",
     *      "inbound_sn": "TI80000230306001",
     *      "updated_at": "2023-03-06T15:36:37.000000Z",
     *      "created_at": "2023-03-06T15:36:37.000000Z",
     *      "tracking_number": "LYRS224941912"
     *  }
     */
    public function store(Request $request)
    {
        try {
            $this->userId = $this->getUserId();
            // 将 $request 的小驼峰参数转换为蛇形
            $snakeCaseData = $this->convertRequestKeysToSnakeCase($request->all());
            // 创建一个新的 Request 实例，包含转换后的数据
            $snakeCaseRequest = new Request($snakeCaseData);
            // 调用 createOrder 方法，传递新的 Request 对象
            $order = $this->createOrder($snakeCaseRequest);
            return $this->response($order);
        } catch (LogicException $e) {
            throw new ApiV3Exception($e->getMessage());
        }
    }
    /**
     * 将请求参数的键名从小驼峰转换为蛇形
     *
     * @param array $data
     * @return array
     */
    private function convertRequestKeysToSnakeCase(array $data)
    {
        $converted = [];
        foreach ($data as $key => $value) {
            if (is_array($value)) {
                $value = $this->convertRequestKeysToSnakeCase($value); // 递归处理嵌套数组
            }
            $converted[Str::snake($key)] = $value;
        }
        return $converted;
    }

    /**
     * @apiGroup 卡车服务
     * @apiName 提交库内操作单
     * @throws LogicException
     * @throws ApiV3Exception
     *
     * @apiVersion 3.0.0
     *
     * @apiHeader {string} Authorization Bearer Token
     *
     * @apiSuccessExample {json} Success-Response:
     * {
     *      "id": 473517498759778304,
     *      "inbound_sn": "TI80000230306009",
     *      "state": "submitted",
     *      "inbound_type": "full",
     *      "container_number": "LYLF2678652",
     *      "user_id": 80000,
     *      "warehouse_id": 1,
     *      "plan_shipping_time": null,
     *      "actual_shipping_time": null,
     *      "finish_time": null,
     *      "created_at": "2023-03-06T15:57:37.000000Z",
     *      "updated_at": "2023-03-06T15:57:48.000000Z",
     *      "tracking_number": "LYLF2678652",
     *      "outbound_orders": [
     *          {
     *              "id": 473517499326009344,
     *              "outbound_sn": "TO80000230306006",
     *              "inbound_id": 473517498759778304,
     *              "state": "waiting",
     *              "outbound_type": "truck",
     *              "outbound_dest": "amazon",
     *              "container_number": "LYLF2678652",
     *              "shipping_mark": "860B53TLGL8W",
     *              "shipment_id": "FBA0SO7VIU46",
     *              "is_custom": false,
     *              "warehouse_code": "75P7",
     *              "amazon_ref": "27W1Z615",
     *              "tracking_number": null,
     *              "zipto_ref": null,
     *              "count": 68,
     *              "volume": "5890.00",
     *              "actual_weight": "7218.00",
     *              "remark": null,
     *              "charge_details": null,
     *              "user_id": 80000,
     *              "warehouse_id": 1,
     *              "pallet_count": null,
     *              "pallet_size": null,
     *              "cargo_receipt": null,
     *              "proof_of_delivery": null,
     *              "plan_fba_time": null,
     *              "actual_fba_time": null,
     *              "pallet_time": null,
     *              "ready_time": null,
     *              "shipping_time": null,
     *              "pickup_time": null,
     *              "created_at": "2023-03-06T15:57:37.000000Z",
     *              "updated_at": "2023-03-06T15:57:48.000000Z",
     *              "pallet_size_l": 48,
     *              "pallet_size_w": 40,
     *              "pallet_size_h": 0,
     *              "address": {
     *                  "country": "US",
     *                  "state": "TG",
     *                  "city": "city",
     *                  "street1": "fugiat nulla ad adipisicing",
     *                  "postal_code": "6217336974",
     *                  "phone": "18174563684",
     *                  "email": "e.xjijvkdi@qq.com"
     *              }
     *          }
     *      ]
     *  }
     */
    public function submit(string $inboundSnOrOrderId)
    {
        try {
            $this->getUserId();
            $order = $this->getPostOrder($inboundSnOrOrderId);
            if ($order->currentState() !== TruckInboundOrder::STATE_DRAFT) {
                throw new ApiV3Exception(Helper::trans('v3.truck-inbound-order.submit.already-submitted'));
            }
            $order->runEvent('submit');
            return $this->response($order);
        } catch (LogicException | ApiV3Exception $e) {
            throw new ApiV3Exception($e->getMessage());
        }
    }

    /**
     * @apiGroup 卡车服务
     * @apiName 作废库内操作单
     *
     * @apiVersion 3.0.0
     *
     * @apiHeader {string} Authorization Bearer Token
     *
     * @apiSuccessExample {json} Success-Response:
     * {
     *      "message": "操作成功"
     *  }
     * @throws ApiV3Exception
     */
    public function delete(string $inboundSnOrOrderId)
    {
        try {
            $this->getUserId();
            $order = $this->getPostOrder($inboundSnOrOrderId);
            $this->deleteOrder($order);
            $order->address;  /** @phpstan-ignore-line */
            return $this->response(Helper::trans('truck-inbound-order.delete.success'));
        } catch (LogicException $e) {
            throw new ApiV3Exception($e->getMessage());
        }
    }
}
