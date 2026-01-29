<?php

namespace App\Http\Requests\Admin\WarehousesStorage;

use App\Commodity;
use App\Helper;
use App\Services\Global\Validation\GeneralParameterValidation\GeneralParameterValidationParams;
use Illuminate\Foundation\Http\FormRequest;

class GetStockBarcodeRecommendRequest extends FormRequest
{
    public function rules(): array
    {
        $rules = [
            'entryId' => [
                'required',
                'string'
            ],
            'barCode' => [
                'required',
                'string',
                function ($attribute, $value, $fail) {
                    // 查看一下产品是否存在
                    $commodity = Commodity::query()->where('barCode', $value)->first();
                    if (empty($commodity)) {
                        return $fail(
                            Helper::trans('validation.commodity_not_exists', [
                                'barCode' => $value
                            ])
                        );
                    }
                    $this->offsetSet('commodity', $commodity);
                }
            ],
        ];

        return array_merge(
            $rules,
            GeneralParameterValidationParams::validateWarehouseIdBigRequired()['rule']
        );
    }
}
