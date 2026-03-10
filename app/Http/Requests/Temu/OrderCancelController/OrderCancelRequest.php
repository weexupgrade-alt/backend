<?php

namespace App\Http\Requests\Temu\OrderCancelController;

use App\Http\Requests\Temu\Common\CommonRequest;
use App\Http\Requests\Request;

class OrderCancelRequest extends Request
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
            'batchOrderNo' => 'required|string',
        ]);
    }
}
