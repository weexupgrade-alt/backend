<?php

namespace App\Http\Requests\Admin\UserPanel;

use Illuminate\Foundation\Http\FormRequest;

class TakeTruckChargesTransferRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'name' => [
                'string'
            ],
            'warehouse_id' => [
                'numeric',
                'min:0'
            ],
            'mode' => [
                'string',
            ],
        ];
    }
}
