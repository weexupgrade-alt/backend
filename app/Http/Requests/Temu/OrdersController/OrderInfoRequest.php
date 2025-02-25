<?php

namespace App\Http\Requests\Temu\OrdersController;

use App\Http\Requests\Temu\Common\CommonRequest;
use Illuminate\Foundation\Http\FormRequest;

class OrderInfoRequest extends FormRequest
{
    use CommonRequest;

    public function rules(): array
    {
        return array_merge(self::$commonRules, [
            'cwProviderCode' => 'required|string',
            'cwProviderName' => 'required|string',
            'cwCustomCode' => 'required|string',
            'cwAppKey' => 'required|string',
            'platform' => 'required|string',
            'batchOrderNo' => 'required|string',
        ]);
    }
}
