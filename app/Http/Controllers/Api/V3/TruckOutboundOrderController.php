<?php

namespace App\Http\Controllers\Api\V3;

use App\Exceptions\ApiV3Exception;
use App\Exceptions\LogicException;
use App\Helper;
use App\Http\Controllers\Traits\TruckOutboundOrderTrait;
use App\Services\Global\Validation\GeneralParameterValidation\GeneralParameterValidationParams;
use Illuminate\Support\Facades\Auth;

class TruckOutboundOrderController extends ApiController
{
    use TruckOutboundOrderTrait;

    protected $userId;

    /**
     * @throws ApiV3Exception
     */
    public function getUserId()
    {
        $user = Auth::user();
        if (empty($user) || !$user->can_use_truck_service) {
            throw new ApiV3Exception(Helper::trans('v3.truck-outbound-order.get-user-id.not-enabled'));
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
     * @apiGroup 卡车服务
     * @apiName 获取操作条目详情
     * @api {get} /api/v1/truck-service/outbound-orders/:id 获取操作条目详情
     *
     * @apiVersion 3.0.0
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
            $this->getUserId();
            $order = $this->getOrder($id);
            return $this->response($order);
        } catch (LogicException $e) {
            throw new ApiV3Exception($e->getMessage());
        }
    }
}
