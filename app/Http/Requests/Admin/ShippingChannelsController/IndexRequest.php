<?php

namespace App\Http\Requests\Admin\ShippingChannelsController;

use App\Services\Global\Validation\GeneralParameterValidation\GeneralParameterValidationParams;
use Illuminate\Foundation\Http\FormRequest;

class IndexRequest extends FormRequest
{
    public function rules(): array
    {
        return GeneralParameterValidationParams::validateWarehouseId()['rule'];
    }
}
