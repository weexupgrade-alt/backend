<?php

namespace App\Http\Requests\Admin\UserPanel;

use App\Services\Internal\UserPanel\UserPanelService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class GetChargePackagesTransferRequest extends FormRequest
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
