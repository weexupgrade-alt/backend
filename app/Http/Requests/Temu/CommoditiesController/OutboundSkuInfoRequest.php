<?php

namespace App\Http\Requests\Temu\CommoditiesController;

use App\Http\Requests\Temu\Common\CommonRequest;
use App\Http\Requests\Request;

class OutboundSkuInfoRequest extends Request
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
