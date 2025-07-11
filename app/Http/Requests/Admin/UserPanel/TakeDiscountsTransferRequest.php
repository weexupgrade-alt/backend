<?php

namespace App\Http\Requests\Admin\UserPanel;

use App\Services\Internal\UserPanel\UserPanelService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class TakeDiscountsTransferRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'name' => [
                'string',
            ],
            'warehouse_id' => [
                'numeric',
                'min:0',  // 检验最小为0
            ],
            'mode' => [
                'string',
                Rule::in(UserPanelService::getUserPanelModeList()),
            ],
            'product_type' => [
                'string',
                Rule::in(UserPanelService::getUserPanelProductTypeList()),
            ],
            'discount_type' => [
                'string',
                Rule::in(UserPanelService::getUserPanelDiscountTypeList()),
            ],
        ];
    }
}
