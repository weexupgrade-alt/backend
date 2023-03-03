<?php

namespace App\Http\Controllers\Api\V1;

use Auth;
use App\User;
use Carbon\Carbon;
use Illuminate\Http\Request;
use App\Models\TruckInboundOrder;
use App\Exceptions\LogicException;
use App\Http\Controllers\Traits\TruckInboundOrderTrait;

class TruckInboundOrderController extends ApiController
{
    use TruckInboundOrderTrait;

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
     * @apiName 获取入单列表
     * @api {get} /api/v1/truck-service/inbound-orders 获取入单列表
     *
     * @apiVersion 1.0.0
     *
     * @apiHeader {string} Authorization Bearer Token
     *
     * @apiBody {string="draft","submitted","processing","finished","uncharged"} [state] 入单状态(草稿/已提交/处理中/已完成/未扣费)
     * @apiBody {string="express","partly","full"} [inbound_type] 来货方式(快递/散卡/整柜)
     * @apiBody {string{..16}} [inbound_sn] 入单号
     * @apiBody {string{..11}} [container_number] 柜号
     * @apiBody {number} [warehouse_id] 仓库ID
     * @apiBody {string{..30}} [shipping_mark] 外箱唛
     * @apiBody {number} [limit] 每页数量
     * @apiBody {number} [page] 页数
     */
    public function index(Request $request)
    {
        try {
            $query = TruckInboundOrder::query();
            $this->user_id = $this->getUserId();
            $res = $this->buildQuery($query, $request)->paginate(request('limit', 50));
            return response()->json($res);
        } catch (LogicException $e) {
            return response()->json(['message'=>$e->getMessage()], 400);
        }
    }
    /**
     * @apiGroup 卡车服务
     * @apiName 获取入单详情
     * @api {get} /api/v1/truck-service/inbound-orders/:id 获取入单详情
     *
     * @apiVersion 1.0.0
     *
     * @apiHeader {string} Authorization Bearer Token
     *
     * @apiParam {number} id 入单ID
     */
    public function show($id)
    {
        try {
            $this->user_id = $this->getUserId();
            $order = $this->getOrder($id);
            $order->outboundOrders;
            return response()->json($order);
        } catch (LogicException $e) {
            return response()->json(['message'=>$e->getMessage()], 400);
        }
    }
    /**
     * @apiGroup 卡车服务
     * @apiName 创建入单
     * @api {post} /api/v1/truck-service/inbound-orders 创建入单
     *
     * @apiVersion 1.0.0
     *
     * @apiHeader {string} Authorization Bearer Token
     *
     * @apiBody {string="express","partly","full"} inbound_type 来货方式(快递/散卡/整柜)
     * @apiBody {string} container_number 柜号
     * @apiBody {integer} warehouse_id 仓库ID
     * @apiBody {object[]} outbound_orders 出单
     * @apiBody {string="express","truck","hold"} outbound_orders.0.outbound_type 派送类型(快递/卡派/暂存)
     * @apiBody {string{..30}} outbound_orders.0.shipping_mark 外箱唛
     * @apiBody {boolean} outbound_orders.0.is_custom 是否自提
     * @apiBody {number} outbound_orders.0.warehouse_id 仓库ID
     * @apiBody {number{1-10000}} outbound_orders.0.count 件数
     * @apiBody {number{1-10000}} outbound_orders.0.volume 体积
     * @apiBody {number{1-10000}} outbound_orders.0.actual_weigth 实重
     * @apiBody {string{2}} outbound_orders.0.country 收货国家
     * @apiBody {string{2}} outbound_orders.0.state 收货州
     * @apiBody {string{..30}} outbound_orders.0.city 收货城市
     * @apiBody {string{..255}} outbound_orders.0.street1 收货地址1
     * @apiBody {string{..255}} [outbound_orders.0.street2] 收货地址2
     * @apiBody {string{5..10}} outbound_orders.0.postal_code 邮编
     * @apiBody {string{..15}} outbound_orders.0.phone 电话(电话邮箱必须填一个)
     * @apiBody {string} [outbound_orders.0.email] 邮箱(电话邮箱必须填一个)
     * @apiBody {string{..12}} [outbound_orders.0.shipment_id] AmazonFBA参考号
     * @apiBody {string{..8}} [outbound_orders.0.amazon_ref] AmazonFBAPO号
     * @apiBody {string{4}} [outbound_orders.0.warehouse_code] Amazon仓库编码
     * @apiBody {string{..1024}} [outbound_orders.0.tracking_number] 快递单号
     * @apiBody {string{16,17}} [outbound_orders.0.zipto_ref] 至美通头程号
     * @apiBody {string{..1024}} [outbound_orders.0.remark] 备注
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
