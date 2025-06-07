<?php

namespace App\Http\Requests\Admin\AdminUsersController;

use App\AdminUser;
use App\Helper;
use App\Rules\SnowflakeId;
use Illuminate\Foundation\Http\FormRequest;

class EditRequest extends FormRequest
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
                        return $fail(Helper::trans('admin-users.edit.not-exist'));
                    }

                    $this->offsetSet('admin', $adminUser);
                }
            ],
        ];
    }

    protected function prepareForValidation()
    {
        $this->merge([
            'id' => $this->route('admin_user')
        ]);
    }
}
