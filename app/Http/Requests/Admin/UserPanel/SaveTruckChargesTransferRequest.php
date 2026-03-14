<?php

namespace App\Http\Requests\Admin\UserPanel;

use App\Http\Requests\Request;

class SaveTruckChargesTransferRequest extends Request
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
