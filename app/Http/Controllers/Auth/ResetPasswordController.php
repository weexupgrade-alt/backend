<?php

namespace App\Http\Controllers\Auth;

use App\Helper;
use App\Http\Controllers\Controller;
use App\SmsCode;
use App\User;
use Illuminate\Foundation\Auth\ResetsPasswords;
use Illuminate\Http\Request;

class ResetPasswordController extends Controller
{
    /*
    |--------------------------------------------------------------------------
    | Password Reset Controller
    |--------------------------------------------------------------------------
    |
    | This controller is responsible for handling password reset requests
    | and uses a simple trait to include this behavior. You're free to
    | explore this trait and override any methods you wish to tweak.
    |
    */
    use ResetsPasswords;

    /**
     * Where to redirect users after resetting their password.
     *
     * @var string
     */
    protected $redirectTo = '/home';

    /**
     * Create a new controller instance.
     *
     * @return void
     */
    public function __construct()
    {
        $this->middleware('guest');
    }

    protected function passwordRules()
    {
        return Helper::strongPasswordValidations([
            'required',
            'min:8',
            'max:32',
            'confirmed'
        ]);
    }

    /**
     * Get the password reset validation rules.
     *
     * @return array
     */
    protected function rules()
    {
        return [
            'token' => 'required',
            'email' => 'required|email',
            'password' => $this->passwordRules(),
        ];
    }

    public function resetByMobile(Request $request)
    {
        $this->validate($request, [
            'mobile' => 'required',
            'mobile_country_code' => 'required|integer',
            'mobileCode' => 'required|integer',
            'userIdentifier' => [
                'required',
                function ($attribute, $value, $fail) {
                    if (is_numeric($value)) { // 避免很多用户填写了 手机号，导致去查询用户表报错， 在这里校验如果是填写数字，则必须是80000-90000之间的数字
                        if ($value < 80000 || $value > 90000) {
                            $fail(Helper::trans('reset-password.reset-by-mobile.user-id-error'));
                        }
                    }
                },
            ],
            'password' => $this->passwordRules(),
        ], [
            'password.regex' => Helper::trans('reset-password.reset-by-mobile.password-format'),
        ]);
        $data = $request->all();
        $query = User::query()->where('mobile_country_code', $data['mobile_country_code'])
            ->where('mobile', $data['mobile']);
        // 除手机号外，还要根据user id 或 user name来匹配用户。
        if (Helper::isIntNum($data['userIdentifier'])) {
            $query->where(function ($query) use ($data) {
                $query->where('username', $data['userIdentifier'])
                    ->orWhere('id', $data['userIdentifier']);
            });
        } else {
            $query->where('username', $data['userIdentifier']);
        }
        $users = $query->get();

        if ($users->count() > 1) {
            return $this->response([], Helper::trans('reset-password.reset-by-mobile.multiple-users'), 400);
        }
        if ($users->count() < 1) {
            return $this->response([], Helper::trans('reset-password.reset-by-mobile.user-not-found'), 400);
        }
        $user = $users->first();

        $codeCheck = SmsCode::checkCode($data['mobile_country_code'], $data['mobile'], $data['mobileCode']);
        if (true !== $codeCheck) {
            return $this->response([], $codeCheck['errMsg'], 400);
        }

        $this->resetPassword($user, $data['password']);

        return $this->response(['username' => $user->username]);
    }
}
