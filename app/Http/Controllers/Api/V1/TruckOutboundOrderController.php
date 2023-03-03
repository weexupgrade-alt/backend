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
     * @apiName 获取出单列表
     * @api {get} /api/v1/truck-service/outbound-orders 获取出单列表
     *
     * @apiVersion 1.0.0
     *
     * @apiHeader {string} Authorization Bearer Token
     *
     * @apiBody {string="draft","waiting","sorted","request_pause","paused","waiting_for_ship","finished","uncharged"} [state] 出单状态(草稿/已提交/处理中/已完成/未扣费)
     * @apiBody {string="express","truck","hold"} [outbound_type] 派送方式(快递/卡派/暂存)
     * @apiBody {string="amazon","zipto","private"} [outbound_type] 目的地(亚马逊/至美通/私人地址)
     * @apiBody {string{..11}} [container_number] 柜号
     * @apiBody {string{..30}} [shipping_mark] 外箱唛
     * @apiBody {number} [warehouse_id] 仓库ID
     * @apiBody {integer} [limit] 每页数量
     * @apiBody {integer} [page] 页数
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
     * @apiName 获取出单详情
     * @api {get} /api/v1/truck-service/outbound-orders/:id 获取出单详情
     *
     * @apiVersion 1.0.0
     *
     * @apiHeader {string} Authorization Bearer Token
     *
     * @apiParam {number} id 出单ID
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
     * @apiName 创建出单
     * @api {post} /api/v1/truck-service/outbound-orders 创建出单
     *
     * @apiVersion 1.0.0
     *
     * @apiHeader {string} Authorization Bearer Token
     *
     * @apiBody {number} inbound_id 出单
     * @apiBody {string="express","truck","hold"} outbound_type 派送类型(快递/卡派/暂存)
     * @apiBody {string{..30}} shipping_mark 外箱唛
     * @apiBody {boolean} is_custom 是否自提
     * @apiBody {number} warehouse_id 仓库ID
     * @apiBody {number{1-10000}} count 件数
     * @apiBody {number{1-10000}} volume 体积
     * @apiBody {number{1-10000}} actual_weigth 实重
     * @apiBody {string{2}} country 收货国家
     * @apiBody {string{2}} state 收货州
     * @apiBody {string{..30}} city 收货城市
     * @apiBody {string{..255}} street1 收货地址1
     * @apiBody {string{..255}} [street2] 收货地址2
     * @apiBody {string{5..10}} postal_code 邮编
     * @apiBody {string{..15}} phone 电话(电话邮箱必须填一个)
     * @apiBody {string} [email] 邮箱(电话邮箱必须填一个)
     * @apiBody {string{..12}} [shipment_id] AmazonFBA参考号
     * @apiBody {string{..8}} [amazon_ref] AmazonFBAPO号
     * @apiBody {string{4}} [warehouse_code] Amazon仓库编码
     * @apiBody {string{..1024}} [tracking_number] 快递单号
     * @apiBody {string{16,17}} [zipto_ref] 至美通头程号
     * @apiBody {string{..1024}} [remark] 备注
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
