<?php

namespace App\Http\Controllers\Mobile;

use App\AdminUser;
use App\Exceptions\LogicException;
use App\Http\Controllers\Controller;
use App\Models\AdminLogin;
use App\Models\AppCodeLogin;
use Illuminate\Http\Request;
use App\Helper;
use App\Setting;

class MobileAppController extends Controller
{
    public const APP_VERSION_KEY = 'APP-VERSION';

    public function getLatestVersion()
    {
        Helper::deprecatedLog('MobileAppController::getLatestVersion');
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
        $token = auth('admin')->login($user); /** @phpstan-ignore-line */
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
    public function githubRelease(Request $request)
    {
        $currentVersion = Setting::get(self::APP_VERSION_KEY, '1');
        // GITHUB 鉴权
        if ($this->verifySignature($request->json()->all(), $request->headers->get('X-Hub-Signature-256', ''))) {
            if ($request->input('action') == 'published') {
                preg_match('/\d+(?:\.\d+)+/', $request->input('release'), $match); // 只获取正确格式的版本号
                $release = $match[0] ?? '0';
                if (Helper::compareVersions($release, $currentVersion) === 1) {
                    Setting::set(self::APP_VERSION_KEY, $release);
                    // 更新成功后返回新的版本号
                    return response()->json(['version' => $release]);
                }
            }
        }
        // 默认返回当前版本号
        return response()->json(['version' => $currentVersion]);
    }

    /**
     * 验证 Webhook 签名
     */
    private function verifySignature(array $payload, string $signature): bool
    {
        $secret = config('mobile.webhook.secret');
        // GitHub 使用 HMAC SHA256 签名
        $expectedSignature = 'sha256=' . hash_hmac('sha256', json_encode($payload), $secret);

        // 使用时间安全的字符串比较来防止时序攻击
        return hash_equals($expectedSignature, $signature);
    }
}
