<?php

namespace App\Http\Requests\Api\V3;

use App\Rules\ERPSupportedValidation;
use App\Services\GeneralParameterValidation\GeneralParameterValidationParams;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class InboundOrderIndexRequest extends FormRequest
{
    public function rules(): array
    {
        return array_merge([
            //逗号隔开的入库单ID 不能超过50个
            'multiEntryIds'        => 'nullable|string',
            'warehouseId'          => GeneralParameterValidationParams::$validateWarehouseIdBig['rule']['warehouseId'],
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
            'multiEntryIds.string'          => '入库单ID必须是字符串',
            'warehouseId.integer'           => '仓库ID必须是整数',
            'warehouseId.min'               => '仓库ID必须大于0',
            'entryType.string'              => '发货类型必须是字符串',
            'multiTrackingNumbers.string'   => '运单号或柜号必须是字符串',
            'createdAtDateRange.string'     => '创建时间范围必须是字符串',
            'createdAtDateRange.date_range' => '创建时间范围格式错误',
            ],
            GeneralParameterValidationParams::$validateErpNameMessage,
            GeneralParameterValidationParams::$validateLimitMessage
        );
    }
}
