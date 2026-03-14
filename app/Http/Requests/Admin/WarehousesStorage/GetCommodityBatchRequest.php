<?php

namespace App\Http\Requests\Admin\WarehousesStorage;

use App\Commodity;
use App\Helper;
use App\Services\Global\Validation\GeneralParameterValidation\GeneralParameterValidationParams;
use App\Http\Requests\Request;

class GetCommodityBatchRequest extends Request
{
    public function rules()
    {
        $rules = [
            'barCode' => [
                'required',
                'letters',
                'min:5',
                'max:35',
                function ($attribute, $value, $fail) {
                    $commodity = Commodity::query()->where('barCode', $value)->first();
                    if (empty($commodity)) {
                        $fail(
                            Helper::trans('warehouse-storage.get-commodity-batch.not-found')
                        );
                    }
                    $this->offsetSet('commodity', $commodity);
                }
            ],
        ];
        return array_merge(
            $rules,
            GeneralParameterValidationParams::validateWarehouseIdRequired()['rule']
        );
    }
}
