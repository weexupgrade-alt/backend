<?php

namespace App\Http\Requests\Admin\UserPanel;

use App\Services\Internal\UserPanel\UserPanelService;
use App\Http\Requests\Request;
use Illuminate\Validation\Rule;

class GetChargePackagesTransferRequest extends Request
{
    public function rules(): array
    {
        return [
            'package_name' => [
                'string',
                'nullable',
            ],
            'package_type' => [
                'string',
                'nullable',
                Rule::in(UserPanelService::getUserPanelPackageTypeList()),
            ],
        ];
    }
}
