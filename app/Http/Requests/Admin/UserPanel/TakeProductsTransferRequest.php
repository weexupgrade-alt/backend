<?php

namespace App\Http\Requests\Admin\UserPanel;

use App\Services\Internal\UserPanel\UserPanelService;
use App\Http\Requests\Request;
use Illuminate\Validation\Rule;

class TakeProductsTransferRequest extends Request
{
    public function rules(): array
    {
        return [
            'name' => [
                'string',
            ],
            'warehouse_id' => [
                'numeric',
            ],
            'mode' => [
                'string',
                Rule::in(UserPanelService::getUserPanelProductTypeList()),
            ],
            'key' => [
                'string',
            ],
        ];
    }
}
