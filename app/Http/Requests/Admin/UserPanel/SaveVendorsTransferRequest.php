<?php

namespace App\Http\Requests\Admin\UserPanel;

use App\Services\Internal\UserPanel\UserPanelService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SaveVendorsTransferRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'name' => [
                'string',
            ],
            'config_draft' => [
                'array',
            ],
            'warehouse_id' => [
                'numeric',
                'min:0',
            ],
            'mode' => [
                'string',
                Rule::in(UserPanelService::getUserPanelVendorModeList()),
            ],
            'type' => [
                'string',
            ]
        ];
    }
}
