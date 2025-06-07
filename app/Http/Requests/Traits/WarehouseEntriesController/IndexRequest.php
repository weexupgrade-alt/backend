<?php

namespace App\Http\Requests\Traits\WarehouseEntriesController;

use App\InboundOrder;
use App\Services\Global\Validation\GeneralParameterValidation\GeneralParameterValidationParams;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class IndexRequest extends FormRequest
{
    public function rules(): array
    {
        $rule = [
            'exportExcel' => [
                Rule::in(GeneralParameterValidationParams::$validateBoolean)
            ],
            'state' => [
                'nullable',
                Rule::in([
                    InboundOrder::SHOW_STATE_DELETED,
                    InboundOrder::SHOW_STATE_STOCKING,
                    InboundOrder::STATE_DRAFT,
                    InboundOrder::STATE_CONFIRMED,
                    InboundOrder::STATE_SHIPPING,
                    InboundOrder::STATE_RESERVED,
                    InboundOrder::STATE_ON_SHELVES,
                    'user_shipping',
                ])
            ],
            'entryId' => [
                'nullable',
                'string',
            ],
            'isTransport' => [
                Rule::in(GeneralParameterValidationParams::$validateBoolean)
            ],
            'filterZeroBoxEntry' => [
                Rule::in(GeneralParameterValidationParams::$validateBoolean)
            ],
            'isOfficialShipper' => [
                Rule::in(GeneralParameterValidationParams::$validateBoolean)
            ],
            'entryType' => [
                'nullable',
                'alpha',
            ],
            'trackingNumber' => [
                'nullable',
                'string',
            ],
            'queryDateRange' => [
                'nullable',
                'string',
                function ($attribute, $value, $fail) {
                    return GeneralParameterValidationParams::validateDateRange($attribute, $value, $fail);
                },
            ],
        ];
        return array_merge($rule, GeneralParameterValidationParams::validateWarehouseIdBig()['rule']);
    }
}
