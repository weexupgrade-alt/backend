<?php

namespace App\Http\Requests\Admin\UserPanel;

use App\Services\Internal\UserPanel\UserPanelService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SaveChargeItemsTransferRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'name' => [
                'string',
                'required',
            ],
            'package_id' => [
                'numeric',
                'required',
            ],
            'user_id' => [
                'numeric',
                'nullable',
                'min:80000',
            ],
            'warehouse_id' => [
                'numeric',
                'nullable',
                "min:1",
            ],
            'status' => [
                'string',
                'required',
                Rule::in(["enabled", "disabled"]),
            ],
            'start_at' => [
                'date_format:Y-m-d H:i:s',
                'nullable',
            ],
            'end_at' => [
                'date_format:Y-m-d H:i:s',
                'nullable',
            ],
            'config' => [
                'required',
                'array',
            ],
            'config.params' => [
                'nullable',
                'array',
            ],
            'config.depends_on' => [
                'nullable',
                'array',
            ],
            'config.charge_rule' => [
                'nullable',
                'array',
            ],
            'config.charge_price' => [
                'nullable',
                'array',
            ],
            'remark' => [
                'string',
                'nullable',
            ],
        ];
    }
}
