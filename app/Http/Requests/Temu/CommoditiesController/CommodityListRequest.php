<?php

namespace App\Http\Requests\Temu\CommoditiesController;

use App\Http\Requests\Temu\Common\CommonRequest;
use Illuminate\Foundation\Http\FormRequest;

class CommodityListRequest extends FormRequest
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
            'cwSkuCodeList' =>  'required|array',
        ]);
    }
}
