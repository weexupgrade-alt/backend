<?php

namespace App\Http\Requests\Admin\AdminPermissionsController;

use App\Helper;
use App\Models\Acl\AdminPermission;
use App\Rules\SnowflakeId;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'id' => [
                'required',
                'integer',
                'min:1',
                new SnowflakeId('id'),
                'bail',
                function ($attribute, $value, $fail) {
                    if (!$permission = AdminPermission::query()->find($value)) {
                        return $fail(Helper::trans('admin-permissions.permission-not-exist'));
                    }
                    $this->offsetSet('permission', $permission);
                }
            ],
            'key' => [
                'required',
                'string',
                Rule::unique('admin_permissions')->whereNull('deleted_at')->ignore($this->offsetGet('id')),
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

    protected function prepareForValidation(): void
    {
        $this->merge([
            'id' => $this->route('permission'),
        ]);
    }
}
