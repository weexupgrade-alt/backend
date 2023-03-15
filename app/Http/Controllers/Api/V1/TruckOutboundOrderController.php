<?php

namespace App\Http\Controllers\Api\V1;

use Auth;
use App\User;
use Carbon\Carbon;
use Illuminate\Http\Request;
use App\Exceptions\LogicException;
use App\Models\TruckOutboundOrder;
use App\Http\Controllers\Traits\TruckOutboundOrderTrait;

class TruckOutboundOrderController extends ApiController
{
    use TruckOutboundOrderTrait;
    public function __construct()
    {
        $this->is_user = true;
    }

    public function getUserId()
    {
        $user = Auth::user();
        if (empty($user) || !$user->can_use_truck_service) {
            throw new LogicException('尚未开通卡车服务');
        }
        return $user->id;
    }
    /**
     * @apiGroup 卡车服务
     * @apiName 获取操作条目列表
     * @apiDeprecated 暂不开放
     * @api {get} /api/v1/truck-service/outbound-orders 获取操作条目列表
     *
     * @apiVersion 1.0.0
     *
     * @apiHeader {string} Authorization Bearer Token
     *
     * @apiParam {string="draft","waiting","sorted","request_pause","paused","waiting_for_ship","finished","uncharged"} [state] 操作条目状态(草稿/已提交/处理中/已完成/未扣费)
     * @apiParam {string="express","truck","hold"} [outbound_type] 派送方式(快递/卡派/暂存)
     * @apiParam {string="amazon","zipto","private"} [outbound_dest] 目的地(亚马逊/至美通/私人地址)
     * @apiParam {string{..11}} [container_number] 柜号 [4位字母+7位数字]
     * @apiParam {string{..30}} [shipping_mark] 外箱唛 [字母数字]
     * @apiParam {integer} [warehouse_id] 仓库ID
     * @apiParam {integer} [limit] 每页数量
     * @apiParam {integer} [page] 页数
     *
     * @apiSuccessExample {json} Success-Response:
     * {
     *      "data": [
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
    public function index(Request $request)
    {
        try {
            $this->user_id = $this->getUserId();
            $query = TruckOutboundOrder::query();
            $res = $this->buildQuery($query, $request)->paginate(request('limit', 50));
            return response()->json($res);
        } catch (LogicException $e) {
            return response()->json(['message'=>$e->getMessage()], 400);
        }
    }
    /**
     * @apiGroup 卡车服务
     * @apiName 获取操作条目详情
     * @api {get} /api/v1/truck-service/outbound-orders/:id 获取操作条目详情
     *
     * @apiVersion 1.0.0
     *
     * @apiHeader {string} Authorization Bearer Token
     *
     * @apiParam {string} id 操作条目ID
     *
     * @apiSuccessExample {json} Success-Response:
     * {
     *      "id": 471992578233995264,
     *      "outbound_sn": "TO81137230302005",
     *      "inbound_id": 471992578145914880,
     *      "state": "finished",
     *      "outbound_type": "express",
     *      "outbound_dest": "private",
     *      "container_number": "QWEQ3112451",
     *      "shipping_mark": "KLJDF92342SD",
     *      "shipment_id": null,
     *      "is_custom": false,
     *      "warehouse_code": null,
     *      "amazon_ref": null,
     *      "tracking_number": "OISDF90234234",
     *      "zipto_ref": null,
     *      "count": 100,
     *      "volume": "100.00",
     *      "actual_weight": "100.00",
     *      "remark": null,
     *      "charge_details": null,
     *      "user_id": 81137,
     *      "warehouse_id": 2,
     *      "pallet_count": null,
     *      "pallet_size": null,
     *      "cargo_receipt": null,
     *      "proof_of_delivery": null,
     *      "plan_fba_time": null,
     *      "actual_fba_time": null,
     *      "pallet_time": null,
     *      "ready_time": "2023-03-02T10:59:32.000000Z",
     *      "shipping_time": "2023-03-02T11:00:23.000000Z",
     *      "pickup_time": null,
     *      "created_at": "2023-03-02T10:58:07.000000Z",
     *      "updated_at": "2023-03-02T11:00:23.000000Z",
     *      "pallet_size_l": 48,
     *      "pallet_size_w": 40,
     *      "pallet_size_h": 0,
     *      "address": {
     *          "country": "us",
     *          "state": "ul",
     *          "city": "losangelos",
     *          "street1": "test private address",
     *          "street2": "",
     *          "postal_code": "098232342",
     *          "phone": "",
     *          "email": "test@zipto.cn"
     *      }
     *  }
     */
    public function show($id)
    {
        try {
            $this->user_id = $this->getUserId();
            $order = $this->getOrder($id);
            $order->address;
            return response()->json($order);
        } catch (LogicException $e) {
            return response()->json(['message'=>$e->getMessage()], 400);
        }
    }
    /**
     * @apiGroup 卡车服务
     * @apiName 创建操作条目
     * @apiDeprecated 暂不开放
     * @api {post} /api/v1/truck-service/outbound-orders 创建操作条目
     *
     * @apiVersion 1.0.0
     *
     * @apiHeader {string} Authorization Bearer Token
     *
     * @apiBody {string} inbound_id 操作条目ID
     * @apiBody {string="express","truck","hold"} outbound_type 派送类型(快递/卡派/暂存)
     * @apiBody {string{..30}} shipping_mark 外箱唛 [字母数字]
     * @apiBody {boolean} is_custom 是否自提
     * @apiBody {integer} warehouse_id 仓库ID
     * @apiBody {integer{1-10000}} count 件数
     * @apiBody {number{0.01-10000}} volume 体积
     * @apiBody {number{0.01-10000}} actual_weight 实重
     * @apiBody {string{2}} country 收货国家
     * @apiBody {string{2}} state 收货州
     * @apiBody {string{..30}} city 收货城市
     * @apiBody {string{..255}} street1 收货地址1
     * @apiBody {string{..255}} [street2] 收货地址2
     * @apiBody {string{5..10}} postal_code 邮编
     * @apiBody {string{..15}} phone 电话(电话邮箱必须填一个)
     * @apiBody {string} [email] 邮箱(电话邮箱必须填一个)
     * @apiBody {string{..12}} [shipment_id] Amazon FBA 参考号 [FBA+9位字母数字]
     * @apiBody {string{..8}} [amazon_ref] Amazon FBA PO号 [字母数字]
     * @apiBody {string{4}} [warehouse_code] Amazon仓库编码 [字母数字]
     * @apiBody {string{..1024}} [tracking_number] 快递单号 [字母数字]
     * @apiBody {string{16,17}} [zipto_ref] 至美通头程号 [(BA/A)开头,15位数字]
     * @apiBody {string{..1024}} [remark] 备注
     *
     * @apiSuccessExample {json} Success-Response:
     * {
     *  "data":{
     *      "id": 471992578233995264,
     *      "outbound_sn": "TO81137230302005",
     *      "inbound_id": 471992578145914880,
     *      "state": "finished",
     *      "outbound_type": "express",
     *      "outbound_dest": "private",
     *      "container_number": "QWEQ3112451",
     *      "shipping_mark": "KLJDF92342SD",
     *      "shipment_id": null,
     *      "is_custom": false,
     *      "warehouse_code": null,
     *      "amazon_ref": null,
     *      "tracking_number": "OISDF90234234",
     *      "zipto_ref": null,
     *      "count": 100,
     *      "volume": "100.00",
     *      "actual_weight": "100.00",
     *      "remark": null,
     *      "charge_details": null,
     *      "user_id": 81137,
     *      "warehouse_id": 2,
     *      "pallet_count": null,
     *      "pallet_size": null,
     *      "cargo_receipt": null,
     *      "proof_of_delivery": null,
     *      "plan_fba_time": null,
     *      "actual_fba_time": null,
     *      "pallet_time": null,
     *      "ready_time": "2023-03-02T10:59:32.000000Z",
     *      "shipping_time": "2023-03-02T11:00:23.000000Z",
     *      "pickup_time": null,
     *      "created_at": "2023-03-02T10:58:07.000000Z",
     *      "updated_at": "2023-03-02T11:00:23.000000Z",
     *      "pallet_size_l": 48,
     *      "pallet_size_w": 40,
     *      "pallet_size_h": 0,
     *      "address": {
     *          "country": "us",
     *          "state": "ul",
     *          "city": "losangelos",
     *          "street1": "test private address",
     *          "street2": "",
     *          "postal_code": "098232342",
     *          "phone": "",
     *          "email": "test@zipto.cn"
     *      }
     *  },
     *  "meta":[],
     *  "message":"操作成功",
     *  "code":200
     *  }
     */
    public function store(Request $request)
    {
        try {
            $this->user_id = $this->getUserId();
            $order = $this->createOrder($request);
            return response()->json($order);
        } catch (LogicException $e) {
            return response()->json(['message'=>$e->getMessage()], 400);
        }
    }
}
