<?php

namespace App\Http\Requests\Admin\UserPanel;

use App\Services\Internal\UserPanel\UserPanelService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SaveChargePackagesTransferRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'package_name' => [
                'string',
                'required',
            ],
            'package_type' => [
                'string',
                Rule::in(UserPanelService::getUserPanelPackageTypeList()),
            ],
            'charge_type' => [
                'string',
                'required',
                Rule::in(UserPanelService::getUserPanelChargeTypeList()),
            ],
            'status' => [
                'string',
                'required',
                Rule::in(["enabled", "disabled"]),
            ],
            'has_discount' => [
                'boolean',
                'required',
            ],
            'config' => [
                'required',
                'array',
            ],
            'config.params' => [
                'nullable',
                'array',
            ],
            'config.depends_on' => [
                'nullable',
                'array',
            ],
            'config.charge_rule' => [
                'nullable',
                'array',
            ],
            'config.charge_price' => [
                'nullable',
                'array',
            ],
            'remark' => [
                'string',
                'nullable',
            ],
        ];
    }
}
