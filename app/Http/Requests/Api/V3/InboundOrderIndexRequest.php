<?php

namespace App\Http\Requests\Api\V3;

use App\Helper;
use App\Services\Global\Validation\GeneralParameterValidation\GeneralParameterValidationParams;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class InboundOrderIndexRequest extends FormRequest
{
    public function rules(): array
    {
        return array_merge([
            //逗号隔开的入库单ID 不能超过50个
            'multiEntryIds'        => 'nullable|string',
            'warehouseId'          => GeneralParameterValidationParams::validateWarehouseIdBig()['rule']['warehouseId'],
            'entryType'            => 'nullable|string',
            'state'                => 'nullable|string',
            'multiTrackingNumbers' => 'nullable|string',
            ///^\d{4}-\d{2}-\d{2} - \d{4}-\d{2}-\d{2}$/ 这个格式 正则匹配
            'createdAtDateRange'   => 'nullable|string|regex:/^\d{4}-\d{2}-\d{2} - \d{4}-\d{2}-\d{2}$/',//创建时间范围
            'isTransport'          => Rule::in(GeneralParameterValidationParams::$validateBoolean),
            'isOfficialShipper'    => Rule::in(GeneralParameterValidationParams::$validateBoolean),
        ], GeneralParameterValidationParams::validateErpName(), GeneralParameterValidationParams::validateLimit());
    }

    public function messages(): array
    {
        return array_merge(
            [
            'multiEntryIds.string'          => Helper::trans('inbound-order.index.multi-entry-ids-string'),
            'warehouseId.integer'           => Helper::trans('inbound-order.index.warehouse-id-integer'),
            'warehouseId.min'               => Helper::trans('inbound-order.index.warehouse-id-min'),
            'entryType.string'              => Helper::trans('inbound-order.index.entry-type-string'),
            'multiTrackingNumbers.string'   => Helper::trans('inbound-order.index.multi-tracking-numbers-string'),
            'createdAtDateRange.string'     => Helper::trans('inbound-order.index.created-at-date-range-string'),
            'createdAtDateRange.date_range' => Helper::trans('inbound-order.index.created-at-date-range-format'),
            ],
            GeneralParameterValidationParams::validateErpNameMessage(),
            GeneralParameterValidationParams::validateLimitMessage()
        );
    }
}
