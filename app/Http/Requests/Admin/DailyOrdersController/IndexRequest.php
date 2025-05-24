<?php

namespace App\Http\Requests\Admin\DailyOrdersController;

use App\Services\Global\Validation\GeneralParameterValidation\GeneralParameterValidationParams;
use Illuminate\Foundation\Http\FormRequest;

class IndexRequest extends FormRequest
{
    public function rules(): array
    {
        return GeneralParameterValidationParams::validateWarehouseIdBig()['rule'];
    }
}
