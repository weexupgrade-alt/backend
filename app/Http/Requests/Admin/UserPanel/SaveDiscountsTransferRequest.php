<?php

namespace App\Http\Requests\Admin\UserPanel;

use App\Services\Internal\UserPanel\UserPanelService;
use App\Http\Requests\Request;
use Illuminate\Validation\Rule;

class SaveDiscountsTransferRequest extends Request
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
