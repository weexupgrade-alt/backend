<?php

namespace App\Http\Requests\Admin\AdminUsersController;

use App\AdminUser;
use App\Helper;
use App\Rules\SnowflakeId;
use Illuminate\Foundation\Http\FormRequest;

class AssignedUsersRequest extends FormRequest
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
                    if (!$admin = AdminUser::query()->find($value)) {
                        return $fail(Helper::trans('admin-users.assigned-users.not-exist'));
                    }

                    $this->offsetSet('admin', $admin);
                }
            ]
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'id' => $this->route('id')
        ]);
    }
}
