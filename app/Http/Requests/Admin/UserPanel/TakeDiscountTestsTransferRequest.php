<?php

namespace App\Http\Requests\Admin\UserPanel;

use App\Services\Internal\UserPanel\UserPanelService;
use App\Http\Requests\Request;
use Illuminate\Validation\Rule;

class TakeDiscountTestsTransferRequest extends Request
{
    public function rules(): array
    {
        return [
            'name' => [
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
                    "pickup_self"
                ]),
            ],
            'product_type' => [
                'string',
                Rule::in(UserPanelService::getUserPanelProductTypeList()),
            ],
        ];
    }
}
