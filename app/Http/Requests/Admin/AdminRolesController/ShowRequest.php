<?php

namespace App\Http\Requests\Admin\AdminRolesController;

use App\AdminRole;
use App\Rules\SnowflakeId;
use Illuminate\Foundation\Http\FormRequest;

class ShowRequest extends FormRequest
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
                    if (!$role = AdminRole::query()->find($value)) {
                        return $fail('对应权限规则不存在');
                    }
                    $this->offsetSet('role', $role);
                }
            ],
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'id' => $this->route('admin_role'),
        ]);
    }
}
