<?php

namespace App\Http\Requests\Admin\UserPanel;

use App\Services\Internal\UserPanel\UserPanelService;
use App\Http\Requests\Request;
use Illuminate\Validation\Rule;

class UpdateChargeItemsTransferRequest extends Request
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
                'date',
                'required',
            ],
            'end_at' => [
                'date',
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
