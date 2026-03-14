<?php

namespace App\Http\Requests\Admin\UserPanel;

use App\Services\Internal\UserPanel\UserPanelService;
use App\Http\Requests\Request;
use Illuminate\Validation\Rule;

class TakeDiscountsTransferRequest extends Request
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
