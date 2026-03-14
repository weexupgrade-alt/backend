<?php

namespace App\Http\Requests\Admin\UserPanel;

use App\Http\Requests\Request;

class TakeTruckChargesTransferRequest extends Request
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
            'id' => [
                'integer',
            ],
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'id' => $this->route('id'),
        ]);
    }
}
