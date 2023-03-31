<?php

namespace App\Http\Requests\Admin\UserPanel;

use App\Services\UserPanel\UserPanelService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SaveDiscountsTransferRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'config_draft' => [
                'required',
                'array',
            ],
            'mode' => [
                'string',
                Rule::in(UserPanelService::GetUserPanelModeList()),
            ],
            'name' => [
                'string',
                Rule::in(UserPanelService::GetUserPanelNameList()),
            ],
            'product_type' => [
                'string',
                Rule::in(UserPanelService::GetUserPanelProductTypeList()),
            ],
            'warehouse_id' => [
                'numeric',
                'min:0',
            ],
        ];
    }
}
