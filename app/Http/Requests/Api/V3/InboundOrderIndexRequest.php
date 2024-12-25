<?php

namespace App\Http\Requests\Api\V3;

use App\Rules\ERPSupportedValidation;
use App\Services\GeneralParameterValidation\GeneralParameterValidationParams;
use Illuminate\Foundation\Http\FormRequest;

class InboundOrderIndexRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'erpName'              => ['required', 'string', new ERPSupportedValidation()],
            //逗号隔开的入库单ID 不能超过50个
            'multiEntryIds'        => 'string',
            'warehouseId'          => GeneralParameterValidationParams::$validateWarehouseIdBig['rule']['warehouseId'],
            'entryType'            => 'string',
            'state'                => 'string',
            'multiTrackingNumbers' => 'string',
            ///^\d{4}-\d{2}-\d{2} - \d{4}-\d{2}-\d{2}$/ 这个格式 正则匹配
            'createdAtDateRange'   => 'nullable|string|regex:/^\d{4}-\d{2}-\d{2} - \d{4}-\d{2}-\d{2}$/',//创建时间范围
            'isTransport'          => 'bool',
            'isOfficialShipper'    => 'bool',
        ];
    }

    public function messages(): array
    {
        return [
            'erpName.required'              => 'ERP名称必须填写',
            'erpName.string'                => 'ERP名称必须是字符串',
            'multiEntryIds.string'          => '入库单ID必须是字符串',
            'warehouseId.integer'           => '仓库ID必须是整数',
            'warehouseId.min'               => '仓库ID必须大于0',
            'entryType.string'              => '发货类型必须是字符串',
            'multiTrackingNumbers.string'   => '运单号或柜号必须是字符串',
            'createdAtDateRange.string'     => '创建时间范围必须是字符串',
            'createdAtDateRange.date_range' => '创建时间范围格式错误',
        ];
    }
}
