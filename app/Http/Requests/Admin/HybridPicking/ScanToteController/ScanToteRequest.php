<?php

namespace App\Http\Requests\Admin\HybridPicking\ScanToteController;

use Illuminate\Foundation\Http\FormRequest;
use App\Services\Global\Validation\GeneralParameterValidation\GeneralParameterValidationParams;

class ScanToteRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array
     */
    public function rules()
    {
        $rules = [
            'tote_sn' => 'alpha_dash|nullable',
            'picking_batch_id' => [
                'integer',
                'min:1'
            ]
        ];
        return array_merge(
            $rules,
            GeneralParameterValidationParams::validateWarehouseIdBig()['rule']
        );
    }
}
