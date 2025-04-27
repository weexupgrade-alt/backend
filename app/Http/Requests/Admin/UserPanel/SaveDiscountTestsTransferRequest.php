<?php

namespace App\Http\Requests\Admin\UserPanel;

use App\Services\Internal\UserPanel\UserPanelService;
use Illuminate\Validation\Rule;

class SaveDiscountTestsTransferRequest extends \Illuminate\Foundation\Http\FormRequest
{
    public function rules(): array
    {
        return [
            'name' => [
                'required',
                'string',
                Rule::in([
                    "shipping",
                    "storage",
                    "transport_storage",
                    "storage_busy_season_addtion",
                    "handle",
                    "change_barcode",
                    "packing",
                    "tray",
                    "pickup_self",
                ]),
            ],
            'product_type' => [
                'required',
                'string',
                Rule::in(UserPanelService::getUserPanelProductTypeList()),
            ],
            'protected_term' => [
                'required',
                'numeric'
            ],
            'test_term' => [
                'required',
                'numeric'
            ],
            'test_amount' => [
                'required',
                'numeric'
            ],
        ];
    }
}
