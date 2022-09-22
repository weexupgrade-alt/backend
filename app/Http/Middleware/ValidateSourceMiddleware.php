<?php

namespace App\Http\Middleware;

use App\Http\Controllers\Traits\ResponseJSON;
use Carbon\Carbon;
use Closure;
use Illuminate\Http\Request;
use Auth;

// 验证请求来源
class ValidateSourceMiddleware
{
    use ResponseJSON;

    // AES加密秘钥
    const ENCRYPT_KEY = 'base64:B5MNtrFbzYpPb26tawOKaAI81djJ0xQT1T3YDk4OS1Y=';
    // AES加密方法
    const ENCRYPT_METHOD = 'aes-256-cbc';
    // 请求有效时限(s)
    const REQUEST_TIME_LIMIT = 60;
    protected $except = [
        'user.dashboard',
        'home.account.confirmed-clause',
        'home.me',
        'home.bar',
        'home.backend-task.active-num',
        'home.account.send-email-code',
        'home.account.change-email',
        'home.account.check-email-verify',
        'home.account.send-email-verify'
    ];
    // 白名单，不受限制
    private $whiteList = [80000];

    public function handle(Request $request, Closure $next)
    {
        $userId = Auth::guard('web')->user()->id;
        if (in_array($userId, $this->whiteList)) {
            return $next($request);
        }
        if (in_array($request->route()->getName(), $this->except)) {
            return $next($request);
        }
        if ($request->has('signature') && $request->input('signature')) {
            $signature = $request->input('signature');
            $decrypted = self::decryptString($signature);
            if ($decrypted === false) {
                return $this->response([], 'Forbidden ', 403);
            }
            parse_str($decrypted, $decryptedData);
            $timestamp = $decryptedData['timestamp'] ?? 0;
            if (Carbon::now()->timestamp - $timestamp > self::REQUEST_TIME_LIMIT) {
                return $this->response([], 'Forbidden ', 403);
            }
        } else {
            return $this->response([], 'Forbidden ', 403);
        }
        return $next($request);
    }

    public function encryptString($value)
    {
        // 生成IV, iv长度固定16
        $ivLength = openssl_cipher_iv_length(self::ENCRYPT_METHOD);
        $iv = openssl_random_pseudo_bytes($ivLength, $isStrong);
        if (false === $iv && false === $isStrong) {
            die('IV generate failed');
        }
        $value = openssl_encrypt($value, self::ENCRYPT_METHOD, self::ENCRYPT_KEY, 0, $iv);
        $iv = base64_encode($iv);
        $json = json_encode(compact('iv', 'value'), JSON_UNESCAPED_SLASHES);
        return base64_encode($json);
    }

    public function decryptString($value)
    {
        $payload = json_decode(base64_decode($value), true);
        $iv = base64_decode($payload['iv']);
        return openssl_decrypt($payload['value'], self::ENCRYPT_METHOD, self::ENCRYPT_KEY, 0, $iv);
    }
}
