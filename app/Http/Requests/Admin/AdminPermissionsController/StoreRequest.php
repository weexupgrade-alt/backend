<?php

namespace App\Http\Requests\Admin\AdminPermissionsController;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'key' => [
                'required',
                'string',
                Rule::unique('admin_permissions')->whereNull('deleted_at')
            ],
            'name' => 'required|string',
            'name_en' => 'required|string',
            'parent_id' => [
                'nullable',
                Rule::exists('admin_permissions', 'id')->whereNull('deleted_at')
            ],
            'depend_permissions' => 'nullable|array',
            'related_menus' => 'nullable|array',
            'values' => 'required_with:parent_id|array',
        ];
    }
}
