<?php

namespace App\Http\Controllers\Mobile;

use App\AdminUser;
use App\Exceptions\LogicException;
use App\Http\Controllers\Controller;
use App\Models\AdminLogin;
use App\Models\AppCodeLogin;
use Illuminate\Http\Request;
use App\Helper;

class MobileAppController extends Controller
{
    public function getLatestVersion()
    {
        $config = config('mobile.releases.latest');

        return $this->response($config);
    }
    public function loginWithCode(Request $request)
    {
        $code = $request->input('code');
        $time = $request->input('time');
        $source = $request->header('Zipto-Source');
        $signature = $request->input('signature');
        // 验证签名
        $encrypted = hash_hmac(config('mobile.encryption.algo'), $code . $time . $source, config('mobile.encryption.key'));
        if ($signature != $encrypted) {
            throw new LogicException(Helper::trans('mobile-app.login-with-code.signature-failed'));
        }
        // 验证code
        $adminId = AppCodeLogin::useCode($code);
        $user = AdminUser::findOrFail($adminId);
        /** @psalm-suppress UndefinedInterfaceMethod  */
        $token = auth('admin')->claims(['exp' => now()->addMinutes(30)])->login($user); /** @phpstan-ignore-line */
        $payload = auth('admin')->payload(); /** @phpstan-ignore-line */
        // 更新登录信息
        AdminLogin::updateOrCreate(
            [
                'admin_id' => $adminId,
                'source' => 'App'
            ],
            [
                'last_login' => now(), // IssuedAt JWT签发时间
                'jwt_id' => $payload->get('jti'), // JWT唯一标识
            ]
        );
        return response()->json([
            'access_token' => $token,
            'user' => $user,
            'token_type' => 'bearer',
            'expires_in' => auth('admin')->factory()->getTTL() * 60
        ]);
    }
}
