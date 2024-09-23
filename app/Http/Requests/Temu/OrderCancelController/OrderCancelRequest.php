<?php

namespace App\Http\Requests\Temu\OrderCancelController;

use App\Http\Requests\Temu\Common\CommonRequest;
use Illuminate\Foundation\Http\FormRequest;

class OrderCancelRequest extends FormRequest
{
    use CommonRequest;

    public function rules(): array
    {
        return array_merge(self::$commonRules, [
            'cwProviderCode' => 'required|string',
            'cwProviderName' => 'required|string',
            'cwCustomCode' => 'required|string',
            'cwAppKey' => 'required|string',
            'cwAccessToken' => 'required|string',
            'platform' => 'required|string',
            'batchOrderNo' => 'required|string',
        ]);
    }
}
