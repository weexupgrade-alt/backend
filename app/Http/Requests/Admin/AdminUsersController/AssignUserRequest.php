<?php

namespace App\Http\Requests\Admin\AdminUsersController;

use App\AdminUser;
use App\Rules\SnowflakeId;
use Illuminate\Foundation\Http\FormRequest;

class AssignUserRequest extends FormRequest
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
                    if (!$adminUser = AdminUser::query()->find($value)) {
                        return $fail('对应管理员不存在');
                    }

                    $this->offsetSet('admin', $adminUser);
                }
            ],
            'checkedIds' => [
                'nullable',
                'string',
            ],
            'unckeckedIds' => [
                'nullable',
                'string',
            ],
        ];
    }

    protected function prepareForValidation()
    {
        $this->merge([
            'id' => $this->route('id')
        ]);
    }
}
