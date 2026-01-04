<?php

namespace App\Http\Controllers\Home;

use App\Exceptions\LogicException;
use App\Helper;
use App\Http\Requests\Home\OutboundOrderDeliveriesController\AddressSaveRequest;
use App\Http\Requests\Home\OutboundOrderDeliveriesController\BatchUploadTrackingRequest;
use App\Http\Requests\Home\OutboundOrderDeliveriesController\UpdateSlipRequest;
use App\OrderAddress;
use App\OutboundOrder;
use App\OutboundOrderDeliveryBox;
use App\Services\Global\Validation\GeneralParameterValidation\GeneralParameterValidationParams;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Validator;

/**
 * 因为去掉了 delivery 层，严格来说这里的控制器应该不存在了，方法都应该移动到 OutboundOrderController 中
 * 但是因为此次修改范围过大，移动接口又会影响权限，所以暂时保留
 */
class OutboundOrderDeliveriesController extends BaseController
{
    public function edit($id)
    {
        throw new \LogicException(Helper::trans('outbound-order-deliveries.edit.deprecated'));
//        $delivery = $this->findResource($id);
//        return $this->response([
//            'delivery' => $delivery,
//            'unfitBarcodes' => [],
//        ]);
    }

    public function batchEditTracking($id)
    {
        throw new \LogicException(Helper::trans('outbound-order-deliveries.batch-edit-tracking.deprecated'));
//        $delivery = $this->findResource($id);
//        return $this->response([
//            'delivery' => $delivery
//        ]);
    }

    public function batchUploadTracking(BatchUploadTrackingRequest $request, $id)
    {
        $order = OutboundOrder::find($id);
        if (!$order) {
            throw new LogicException(Helper::trans('outbound-orders.common.order-not-found'));
        }

        // 如果不是批量中转订单，直接抛出异常
        if ($order->isNotTransfer()) {
            throw new LogicException(Helper::trans('outbound-order-deliveries.batch-upload-tracking.unsupported-order-type', ['order_type' => $order->order_type]));
        }

        $trackings = $request->input('tracking_numbers');

        $trackingList = explode(PHP_EOL, $trackings);

        foreach ($trackingList as $boxIndex => $tracking) {
            // 验证一下跟踪号格式
            Validator::make(
                ['tracking_number' => $tracking],
                GeneralParameterValidationParams::validateTrackingNumber()['rule'],
                GeneralParameterValidationParams::validateTrackingNumber()['message']
            )->validate();

            // 根据Tracking索引找到对应箱子
            $box = $order->boxes()->skip($boxIndex)->take(1)->orderBy("id", "asc")->first();

            // 检查跟踪号是否已被使用
            $boxes = OutboundOrderDeliveryBox::where('outbound_order_boxes.tracking_no', $tracking)
                ->leftjoin('outbound_orders', 'outbound_order_boxes.order_id', '=', 'outbound_orders.id')
                ->where('outbound_orders.state', 'finished')
                ->select("outbound_order_boxes.*")
                ->get();
            if ($tracking && $boxes->isEmpty() === false) {
                return $this->response([], Helper::trans('validate.common.duplicate-tracking'), 422);
            }

            if (!$box) {
                continue;
            }

            $box->tracking_no = Helper::removeBlank($tracking);
            $box->save();
        }
    }

    public function addressEdit($id)
    {
        // 此接口只是查询 delivery 信息，去掉 delivery 一层后，应当作废
        throw new \LogicException(Helper::trans('outbound-order-deliveries.address-edit.deprecated'));

//        $delivery = $this->findResource($id);
//
//        return $this->response([
//            'delivery' => $delivery
//        ]);
    }

    public function addressSave(AddressSaveRequest $request, $id)
    {
        $order = OutboundOrder::find($id);
        if (!$order) {
            return $this->response([], Helper::trans('outbound-order-deliveries.address-save.order-not-found'), 422);
        }
        if (!$order->canChangeAddress()) {
            return $this->response([], Helper::trans('outbound-order-deliveries.address-save.cannot-change-address'), 422);
        }
        $address = $request->only(['country', 'company_name', 'state', 'city', 'street1', 'street2', 'postal_code']);

        if ($order->shipTo) {
            $order->shipTo->update($address);
        } else {
            $deliveryAddress = new OrderAddress($address);
            $order->shipTo()->save($deliveryAddress);
        }

        return $this->response();
    }


    /**
     * 更新订单的箱唛等信息
     * @param int $id 订单ID
     * @param UpdateSlipRequest $request
     * @return JsonResponse
     * @throws LogicException
     */
    public function updateSlip($id, UpdateSlipRequest $request)
    {
        /** @var OutboundOrder|null $order */
        $order = OutboundOrder::find($id);
        if (is_null($order)) {
            throw new LogicException(Helper::trans('outbound-orders.common.order-not-found'));
        }

        // 如果是小包订单，直接抛出异常
        if ($order->isSmallOrder()) {
            throw new LogicException(Helper::trans('outbound-order-deliveries.update-slip.small-order-not-supported'));
        }

        $shippingChannelKey = $request->input('shipping_channel_key', null);
        $packingSlip = $request->input('packing_slip_url', null);
        $billOfLanding = $request->input('bill_of_landing', null);
        $customChannel = $request->input('custom_channel', 0);


        if (
            $order->isThird() &&
            ($billOfLanding || $shippingChannelKey || $customChannel)
        ) {
            throw new \LogicException(Helper::trans('outbound-order-deliveries.update-slip.third-order-only-update-slip'));
        }

        if ($shippingChannelKey) {
            // 如果是批量中转订单，并且不是自提的话，并且选择的是 UPS_GRD渠道，则抛出异常
            if ($order->order_type == OutboundOrder::TYPE_TRANSFER && $shippingChannelKey == 'UPS_GRD' && !$customChannel) {
                throw new LogicException(
                    Helper::trans('outbound-order.forbidden-ups-grd')
                );
            }
            $order->shipping_channel_key = $shippingChannelKey;
        }

        // 自提渠道重置已计算出的运费
        $order->custom_channel = $customChannel;
        if ($customChannel == 1) {
            $order->resetBaseShippingCharge();
        }

        if ($packingSlip) {
            $order->packing_slip_url = $packingSlip;
        }

        if ($billOfLanding) {
            $order->bill_of_landing = $billOfLanding;
        }

        $order->save();

        return $this->response();
    }
}
