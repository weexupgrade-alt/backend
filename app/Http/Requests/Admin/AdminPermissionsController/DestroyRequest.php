<?php

namespace App\Http\Requests\Admin\AdminPermissionsController;

use App\Helper;
use App\Models\Acl\AdminPermission;
use App\Rules\SnowflakeId;
use Illuminate\Foundation\Http\FormRequest;

class DestroyRequest extends FormRequest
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
            ]
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'id' => $this->route('permission'),
        ]);
    }
}
