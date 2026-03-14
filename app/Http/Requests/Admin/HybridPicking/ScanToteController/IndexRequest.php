<?php

namespace App\Http\Requests\Admin\HybridPicking\ScanToteController;

use App\Http\Requests\Request;
use App\Services\Global\Validation\GeneralParameterValidation\GeneralParameterValidationParams;

class IndexRequest extends Request
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array
     */
    public function rules()
    {
        return GeneralParameterValidationParams::validateWarehouseIdBig()['rule'];
    }
}
