<?php

namespace App\Http\Requests\Admin\HybridPicking\ScanToteController;

use Illuminate\Foundation\Http\FormRequest;
use App\Services\Global\Validation\GeneralParameterValidation\GeneralParameterValidationParams;

class IndexRequest extends FormRequest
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
