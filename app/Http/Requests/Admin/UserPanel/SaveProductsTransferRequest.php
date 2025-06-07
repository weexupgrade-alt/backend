<?php

namespace App\Http\Requests\Admin\UserPanel;

use App\Services\Internal\UserPanel\UserPanelService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SaveProductsTransferRequest extends FormRequest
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
                Rule::in(UserPanelService::getUserPanelProductTypeList()),
            ],
            'config' => [
                'array',
            ],
        ];
    }
}
