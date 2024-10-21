<?php

namespace App\Http\Requests\Temu\CooperationController;

use App\Http\Requests\Temu\Common\CommonRequest;
use Illuminate\Foundation\Http\FormRequest;

class CooperationCreateRequest extends FormRequest
{
    use CommonRequest;

    public function rules(): array
    {
        return array_merge(self::$commonRules, [
            'intentionTraceSn' =>  'required|string',
            'cwProviderCode' => 'required|string',
            'cwProviderName' => 'required|string',
            'platform' => 'required|string',
            'cwWarehouseCodeList' => 'required|array',
            'cwWarehouseNameList' => 'required|array',
            'mainCategory' => 'required|string',
            'contactName' => 'required|string',
            'contactPhone' => 'required|string',
            'cargoVolume' => 'nullable|numeric',
            'remark' => 'nullable|string',
        ]);
    }
}
