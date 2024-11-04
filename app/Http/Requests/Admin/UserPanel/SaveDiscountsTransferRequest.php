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
                Rule::in(UserPanelService::getUserPanelModeList()),
            ],
            'name' => [
                'string',
//                Rule::in(UserPanelService::getUserPanelNameList()),
            ],
            'product_type' => [
                'string',
                Rule::in(UserPanelService::getUserPanelProductTypeList()),
            ],
            'discount_type' => [
                'string',
                Rule::in(UserPanelService::getUserPanelDiscountTypeList()),
            ],
            'warehouse_id' => [
                'numeric',
                'min:0',
            ],
        ];
    }
}
