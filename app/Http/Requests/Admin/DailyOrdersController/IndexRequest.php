<?php

namespace App\Http\Requests\Admin\DailyOrdersController;

use App\Services\Global\Validation\GeneralParameterValidation\GeneralParameterValidationParams;
use App\Http\Requests\Request;

class IndexRequest extends Request
{
    public function rules(): array
    {
        return GeneralParameterValidationParams::validateWarehouseIdBig()['rule'];
    }
}
