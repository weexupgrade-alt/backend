<?php

namespace App\Http\Middleware;

use App\Helper;
use App\Http\Controllers\Traits\ResponseJSON;
use App\User;
use Carbon\Carbon;
use Closure;
use Illuminate\Http\Request;
use Auth;
use Illuminate\Support\Facades\Cache;

// 验证请求来源
class ValidateSourceMiddleware
{
    use ResponseJSON;

    // AES加密秘钥
    public const ENCRYPT_KEY = '99e150aabc154d1d9a8b0115d310cdf1';
    // AES加密方法
    public const ENCRYPT_METHOD = 'aes-256-cbc';
    // 请求有效时限(s)
    public const REQUEST_TIME_LIMIT = 60;
    protected $except = [
        'index',
        'user.dashboard',
        'home.account.confirmed-clause',
        'home.me',
        'home.bar',
        'home.backend-task.active-num',
        'home.account.send-email-code',
        'home.account.change-email',
        'home.account.check-email-verify',
        'home.account.send-email-verify',
        'warehouses',

        // 账号登录、登出相关进行排除
        // Host 端
        'admin.dashboard',
        'admin.login',
        'admin.logout',
        'admin.users.login',

        // Client 端
        'login',
        'logout',
        'register',

        // 子账号登录
        'ram-login',

        // 以下链接都是以a标签或者form提交后的redirect链接的形式表示，需要排除
        'admin.batch-outbound-orders.print-pick-list',
        'admin.batch-outbound-orders.print-labels',
        'admin.batch-outbound-orders.bulk-print-labels',
        'admin.return-plan-entries.print-label',
        'bulk.outbound-orders.export-sub-boxes',
        'admin.bulk-warehouse-entries.print',
        'bulk.warehouse-entries.print',
        'bulk.commodities.print',
        'home.user-statements.bill.export',
        'home.commodities.print',
        'home.online-charge.joinpay-callback',
        'home.warehouse-entries.print',
        'home.commodities.print',
    ];
    // 白名单，不受限制
    private $whiteList = [];

    // 临时自动放行名单
    private $tempList = [];

    public function handle(Request $request, Closure $next)
    {
        return $next($request);
        $this->tempList = (array)Cache::get('validateSourceRouteTempList');
        $routeName = $request->route()->getName();

        /** @var User|null $user */
        $user = Auth::guard('web')->user();
        // 白名单用户、白名单路由、redis 临时放行、导出请求 放行
        if (
            ($user && in_array($user->id, $this->whiteList)) ||
            in_array($routeName, $this->except) ||
            in_array($routeName, $this->tempList) ||
            $request->input('exportExcel') || env('APP_ENV') == 'testing'
        ) {
            return $next($request);
        }

        $signature = $request->header('signature') ? $request->header('signature') : $request->input('signature');
        $forbidden = false;
        if ($signature) {
            $timestamp = self::decryptString($signature);
            Helper::writeLog('validate_source', $request->path() . "signature: " . $signature . " timestamp: " . $timestamp);
            if ($timestamp === false || Carbon::now()->timestamp - $timestamp > self::REQUEST_TIME_LIMIT) {
                $forbidden = true;
            }
        } else {
            $msg = '路由：' . $request->path() . '[' . $routeName . '] - 未传签名';
            Helper::writeLog('validate_source', $msg);
            \App\Services\Notify\Feishu::sendNotifyText($msg);
            \array_unshift($this->tempList, $routeName);
            Cache::put('validateSourceRouteTempList', $this->tempList);
            $forbidden = true;
        }
        return $forbidden ? $this->response([], 'Forbidden ', 403) : $next($request);
    }

    public function encryptString($value)
    {
        // 生成IV, iv长度固定16
        $ivLength = openssl_cipher_iv_length(self::ENCRYPT_METHOD);
        $iv = openssl_random_pseudo_bytes($ivLength, $isStrong);
        if (false === $iv && false === $isStrong) {
            die('IV generate failed');
        }
        $encrypted = bin2hex(openssl_encrypt($value, self::ENCRYPT_METHOD, self::ENCRYPT_KEY, 1, $iv));
        $iv = bin2hex($iv);
        return json_encode(compact('iv', 'encrypted'), JSON_UNESCAPED_SLASHES);
    }

    public function decryptString($value)
    {
        $payload = json_decode($value, true);
        $iv = hex2bin($payload['iv']);
        return openssl_decrypt(hex2bin($payload['encrypted']), self::ENCRYPT_METHOD, self::ENCRYPT_KEY, 1, $iv);
    }
}
