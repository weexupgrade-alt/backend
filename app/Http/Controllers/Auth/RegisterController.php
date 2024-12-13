<?php

namespace App\Http\Controllers\Auth;

use App\Helper;
use App\Services\Notify\Feishu;
use App\ShippingChannel;
use App\SmsCode;
use Auth;
use App\User;
use App\Http\Controllers\Controller;
use Illuminate\Auth\Events\Registered;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Validator;
use Illuminate\Foundation\Auth\RegistersUsers;

class RegisterController extends Controller
{
    /*
    |--------------------------------------------------------------------------
    | Register Controller
    |--------------------------------------------------------------------------
    |
    | This controller handles the registration of new users as well as their
    | validation and creation. By default this controller uses a trait to
    | provide this functionality without requiring any additional code.
    |
    */
    use RegistersUsers;

    /**
     * Where to redirect users after registration.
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

    /**
     * Get a validator for an incoming registration request.
     *
     * @param  array $data
     *
     * @return \Illuminate\Contracts\Validation\Validator
     */
    protected function validator(array $data)
    {
        return Validator::make($data, [
            'username' => 'required|max:255|unique:users',
            'email' => 'required|email|max:255|unique:users',
            'name' => 'required',
            'password' => Helper::strongPasswordValidations([
                'required',
                'min:8',
                'max:32',
                'confirmed'
            ]),
            'mobile' => 'required|numeric|unique:users',
            'mobile_country_code' => 'required|integer',
            'sms_code' => ['required', 'integer']
        ]);
    }

    public function register(Request $request)
    {
        $registerData = $request->all();
        $validator = $this->validator($registerData)->errors();
        if ($validator->isNotEmpty()) {
            return response()->json(['errors' => json_encode($validator)], 400);
        }
        //验证手机验证码
        $phoneCodeResult = SmsCode::checkCode($registerData['mobile_country_code'], $registerData['mobile'], $registerData['sms_code']);
        if (true !== $phoneCodeResult) {
            return response()->json(['errors' => json_encode(['sms_code' => [$phoneCodeResult['errMsg']]])], 400);
        }

        event(new Registered($user = $this->create($registerData)));

        if (!$token = auth()->login($user)) {
            return response()->json(['errors' => 'Unauthorized'], 401);
        }

        return $this->respondWithToken($token);
    }

    /**
     * Create a new user instance after a valid registration.
     *
     * @param  array $data
     *
     * @return User
     */
    protected function create(array $data)
    {
        $user = null;
        \DB::transaction(function () use ($data, &$user) {
            if (!isset($data['recommend_user_id'])) {
                $data['recommend_user_id'] = 0;
            }

            $user = User::create([
                'username' => $data['username'],
                'email' => $data['email'],
                'name' => $data['name'],
                'password' => bcrypt($data['password']),
                'address' => $data['address'],
                'mobile_country_code' => $data['mobile_country_code'],
                'mobile' => $data['mobile'],
                'phone' => $data['phone'],
                'email_verify_token' => md5(uniqid()),
                'recommend_user_id' => $data['recommend_user_id'],
                'support_tickets' => true,
            ]);

            if (!$user->id) {
                throw new \Exception('用户创建失败');
            }

            dispatch(function () use ($user) {
                $user->sendEmailVerification();
            })->afterCommit();
        });

        return $user;
    }

    protected function respondWithToken($token)
    {
        return response()->json([
            'access_token' => $token,
            'user' => Auth::guard('web')->user(),
            'redirect' => $this->redirectPath(),
            'token_type' => 'bearer',
            'expires_in' => auth()->factory()->getTTL() * 60
        ]);
    }
}
