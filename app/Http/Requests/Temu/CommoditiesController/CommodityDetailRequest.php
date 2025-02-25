<?php

namespace App\Http\Requests\Temu\CommoditiesController;

use App\Http\Requests\Temu\Common\CommonRequest;
use Illuminate\Foundation\Http\FormRequest;

class CommodityDetailRequest extends FormRequest
{
    use CommonRequest;

    public function rules(): array
    {
        return array_merge(self::$commonRules, [
            'cwProviderCode' => 'required|string',
            'cwProviderName' => 'required|string',
            'cwCustomCode' => 'required|string',
            'cwAppKey' => 'nullable|string',
            'cwAccessToken' => 'required|string',
            'platform' => 'required|string',
            'cwSkuCodeList' =>  'nullable|array',
            'pageSize' => 'required|numeric',
            'pageNo' => 'required|numeric',
            'updateTimeFrom' => 'nullable|numeric',
            'updateTimeTo' => 'nullable|numeric',
        ]);
    }
}
