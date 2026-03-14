<?php

namespace App\Http\Requests\Admin\UserPanel;

use App\Services\Internal\UserPanel\UserPanelService;
use App\Http\Requests\Request;
use Illuminate\Validation\Rule;

class TakeVendorsTransferRequest extends Request
{
    public function rules(): array
    {
        return [
            'name' => [
                'string',
            ],
            'warehouse_id' => [
                'numeric',
                'min:0',
            ],
            'mode' => [
                'string',
                Rule::in(UserPanelService::getUserPanelVendorModeList()),
            ],
            'key' => [
                'string',
            ],
        ];
    }
}
