<?php

namespace App\Http\Controllers\Home;

use App\EmailCode;
use App\Helper;
use App\SmsCode;
use Auth;
use Hash;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class AccountController extends BaseController
{
    public function changePassword(Request $request)
    {
        $this->validate($request, [
            'oldPassword' => 'required',
            'password' => Helper::strongPasswordValidations([
                'required',
                'min:8',
                'max:32',
                'confirmed'
            ]),
        ], [
            'oldPassword.required' => Helper::trans('account.change-password.old-password-required')
        ]);

        $oldPassword = $request->input('oldPassword');
        $password = $request->input('password');

        $user = null;

        // if (app('auth')->guard('user_employee')->user()) {
        //     $user = app('auth')->guard('user_employee')->user();
        // } elseif (app('auth')->user()) {
        $user = app('auth')->user();
        // }

        if (!Hash::check($oldPassword, $user->password)) {
            return $this->response([], Helper::trans('account.change-password.incorrect-password'), 400);
        }

        $user->password = Hash::make($password);
        $user->save();

        return $this->response();
    }

    public function createApiToken()
    {
        $now = microtime(true);
        $user = Auth::user();

        $user_id = $user->id;

        $token = md5($now . $user_id);

        $user->api_token = $token;
        $user->save();

        return $this->response();
    }

    public function sendEmailCode(Request $request)
    {
        $user = $this->user;
        $email = $request->input('email');
        if (empty($email)) { // 给现有邮箱发验证码
            $email = $user->email;
        } else { // 给新邮箱发验证码
            $this->validate($request, [
                'email' => [
                    'email',
                    'max:255',
                    Rule::unique('users')->ignore($user->id)
                ],
            ]);
        }

        EmailCode::sendCode($email, $user);
        return $this->response();
    }

    public function changeEmail(Request $request)
    {
        $user = $this->user;
        $this->validate($request, [
            'email' => [
                'required',
                'email',
                'max:255',
                Rule::unique('users')
            ],
            'emailCode' =>  ['required', 'integer'],
            'mobileCode' =>  ['required', 'integer'],
        ]);

        $newEmail = trim($request->input('email'));
        if ($newEmail === $user->email) {
            return $this->response([], Helper::trans('account.change-email.new-email-required'), 400);
        }
        $mobileCode = $request->input('mobileCode');
        $emailCode = $request->input('emailCode');

        //验证现有手机的验证码，及新邮箱的验证码
        $errors = [];

        \DB::transaction(function () use (&$errors, $user, $newEmail, $emailCode, $mobileCode) {
            //使用事务，防止只错了其中一个验证码的时候，对的那个又要重新生成。
            $mobileCodeCheck = SmsCode::checkCode($user->mobile_country_code, $user->mobile, $mobileCode);
            $emailCodeCheck = EmailCode::checkCode($newEmail, $emailCode, $user);
            if (true !== $mobileCodeCheck) {
                $errors[] = $mobileCodeCheck['errMsg'];
            }
            if (true !== $emailCodeCheck) {
                $errors[] = $emailCodeCheck['errMsg'];
            }
            if (count($errors) > 0) {
                \DB::rollBack();
            }
        });

        if (count($errors) > 0) {
            return $this->response([], join(' | ', $errors), 400);
        } else {
            //验证成功，保存新邮箱
            $user->changeEmail($newEmail, true);
            return $this->response();
        }
    }

    public function changeMobile(Request $request)
    {
        $user = $this->user;
        $this->validate($request, [
            'mobile' => [
                'required',
                'integer',
                Rule::unique('users')
            ],
            'mobile_country_code' => 'required|integer',
            'emailCode' =>  ['required', 'integer'],
            'mobileCode' =>  ['required', 'integer'],
        ]);

        $newMobile = trim($request->input('mobile'));
        $mobileCountryCode = $request->input('mobile_country_code');
        $mobileCode = $request->input('mobileCode');
        $emailCode = $request->input('emailCode');

        //验证现有邮箱的验证码，及新手机的验证码
        $errors = [];

        \DB::transaction(function () use (&$errors, $user, $mobileCountryCode, $newMobile, $emailCode, $mobileCode) {
            //使用事务，防止只错了其中一个验证码的时候，对的那个又要重新生成。
            $mobileCodeCheck = SmsCode::checkCode($mobileCountryCode, $newMobile, $mobileCode);
            $emailCodeCheck = EmailCode::checkCode($user->email, $emailCode, $user);
            if (true !== $mobileCodeCheck) {
                $errors[] = $mobileCodeCheck['errMsg'];
            }
            if (true !== $emailCodeCheck) {
                $errors[] = $emailCodeCheck['errMsg'];
            }
            if (count($errors) > 0) {
                \DB::rollBack();
            }
        });

        if (count($errors) > 0) {
            return $this->response([], join(' | ', $errors), 400);
        } else {
            //验证成功，保存新手机
            $user->changeMobile($newMobile, $mobileCountryCode);
            return $this->response();
        }
    }

    public function checkEmailVerify(Request $request)
    {
        $user = $this->user;
        if (1 === $user->email_verify) {
            return $this->response();
        }
            return $this->response([], Helper::trans('account.check-email-verify.not-verified'), 400);
    }

    public function sendEmailVerify(Request $request)
    {
        $user = $this->user;
        if (1 === $user->email_verify) {
            return $this->response([], Helper::trans('account.send-email-verify.already-verified'), 400);
        }
        $user->sendEmailVerification();
        return $this->response();
    }
}
