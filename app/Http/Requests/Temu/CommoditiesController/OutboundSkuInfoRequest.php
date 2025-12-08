<?php

namespace App\Http\Requests\Temu\CommoditiesController;

use App\Http\Requests\Temu\Common\CommonRequest;
use Illuminate\Foundation\Http\FormRequest;

class OutboundSkuInfoRequest extends FormRequest
{
    use CommonRequest;

    public function rules(): array
    {
        return  array_merge(self::$commonRules, [
            'cwProviderCode' => 'required|string',
            'cwCustomCode' => 'required|string',
            'cwAppKey' => 'nullable|string',
            'cwAccessToken' => 'required|string',
            'trackingNumber' => 'required|string',
        ]);
    }
}
