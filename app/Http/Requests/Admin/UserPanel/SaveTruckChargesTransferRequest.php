<?php

namespace App\Http\Requests\Admin\UserPanel;

use Illuminate\Foundation\Http\FormRequest;

class SaveTruckChargesTransferRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'name' => [
                'string',
                'required',
            ],
            'warehouse_id' => [
                'numeric',
                'min:0',
                'required',
            ],
            'mode' => [
                'string',
                'required',
            ],
            'dock_piers' => [
                'string',
            ],
            'config' => [
                'array',
                'required',
            ],
        ];
    }
}
