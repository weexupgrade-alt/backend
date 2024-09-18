<?php

namespace App\Http\Requests\Temu\CommoditiesController;

use App\Http\Requests\Temu\Common\CommonRequest;
use Illuminate\Foundation\Http\FormRequest;

class SkuInfoListRequest extends FormRequest
{
    use CommonRequest;

    public function rules(): array
    {
        return array_merge(
            self::$commonRules,
            [
                'cwProviderCode' => 'required|string',
                'cwProviderName' => 'required|string',
                'cwCustomCode' => 'required|string',
                'platform' => 'required|string',
                'cwAppKey' => 'nullable|string',
                'cwSkuCodeList' => 'nullable|array',
                'pageSize' => 'nullable|numeric',
                'pageNum' => 'nullable|numeric',
                'updateTimeFrom' => 'nullable|numeric',
                'updateTimeTo' => 'nullable|numeric',
            ]
        );
    }
}
