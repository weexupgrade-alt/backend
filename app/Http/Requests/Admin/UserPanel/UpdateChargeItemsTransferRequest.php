<?php

namespace App\Http\Requests\Admin\UserPanel;

use App\Services\Internal\UserPanel\UserPanelService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateChargeItemsTransferRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'item_id' => [
                'numeric',
                'required',
            ],
            'status' => [
                'string',
                'required',
                Rule::in(["enabled", "disabled"]),
            ],
            'start_at' => [
                'date_format:Y-m-d H:i:s',
                'required',
            ],
            'end_at' => [
                'date_format:Y-m-d H:i:s',
                'required',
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
