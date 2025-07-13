<?php

namespace App\Http\Requests\Admin\Auth\LoginController;

use App\AdminUser;
use App\Helper;
use App\Http\Requests\Request;

class LoginAsOtherAdminRequest extends Request
{
    /**
     * Defining the URL parameters (e.g, `/user/{id}`) allows applying
     * validation rules on them and allows accessing them like request data.
     *
     * @var  array
     */
    protected $urlParameters = [
        'id',
    ];

    public function rules(): array
    {
        return [
            'id' => [
                'required',
                'integer',
                'bail',
                function ($attribute, $value, $fail) {
                    $adminUser = AdminUser::query()->find($value);
                    if (!$adminUser) {
                        return $fail(Helper::trans('admin.auth.login-as-other-admin.admin-user-not-found'));
                    }

                    $this->offsetSet('adminUser', $adminUser);
                }
            ],
        ];
    }
}
