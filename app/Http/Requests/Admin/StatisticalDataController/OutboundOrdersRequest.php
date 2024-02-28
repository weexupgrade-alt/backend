<?php

namespace App\Http\Requests\Admin\StatisticalDataController;

use App\Services\GeneralParameterValidation\GeneralParameterValidationParams;
use Illuminate\Foundation\Http\FormRequest;

/**
 * StatisticalDataController 类里面多个控制前继承此验证类，修改需谨慎
 */
class OutboundOrdersRequest extends FormRequest
{
    public function rules(): array
    {
        return array_merge(
            GeneralParameterValidationParams::$validateUserIdBig['rule'],
            GeneralParameterValidationParams::$validateWarehouseIdBig['rule']
        );
    }
}
