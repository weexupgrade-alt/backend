<?php

namespace App\Services\Business\InboundOrder\Reservation\Validator;

use App\Helper;
use App\Services\Global\Validation\GeneralParameterValidation\GeneralParameterValidationParams;

class ReservationValidate
{
    public static function rules($data): array
    {
        $rules = [
            // 垛口：预约哪个垛口卸货
            'location' => 'required',
            // 订单ASN编码、订单编号，entryId
            'entryId' => 'required',
            // 预约开始时间、预约结束时间
            'start_at' => 'required',
            'end_at' => 'required'
        ];
        return array_merge(
            $rules,
            GeneralParameterValidationParams::validateWarehouseIdRequired()['rule'],
        );
    }

    public static function messages($data): array
    {
        $message =  [
            'location.required' => Helper::trans('reservation.validation.custom.location.required'),
            'entryId.required' => Helper::trans('reservation.validation.custom.entryId.required'),
            'start_at.required' => Helper::trans('reservation.validation.custom.start_at.required'),
            'end_at.required' => Helper::trans('reservation.validation.custom.end_at.required'),
        ];
        return array_merge(
            $message,
            GeneralParameterValidationParams::validateWarehouseIdRequired()['message'],
        );
    }
}
