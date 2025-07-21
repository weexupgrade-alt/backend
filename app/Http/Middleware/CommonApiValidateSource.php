<?php

namespace App\Http\Middleware;

use App\User;
use Closure;
use App\Helper;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;
use App\Services\Internal\Notify\Feishu;
use App\Http\Controllers\Traits\ResponseJSON;
use Illuminate\Support\Facades\Auth;

class CommonApiValidateSource
{
    use ResponseJSON;

    public function handle(Request $request, Closure $next)
    {
        /** @var User|null $user */
        $user = Auth::guard('web')->user();
        if (!$user) {
            /** @var User|null $user */
            $user = \auth('admin')->user();
        }
        $userId = $user ? $user->id : '';
        /** @phpstan-ignore-next-line */
        $routeName = $request->route()->getName();
        // 测试环境跳过
        if (App::environment('testing')) {
            return $next($request);
        }
        $signature = $request->header('signature') ? $request->header('signature') : $request->input('signature');
        $forbidden = false;
        if ($signature) {
            $timestamp = ValidateSourceMiddleware::decryptString($signature);
            Helper::writeLog(
                'temp',
                'CommonApiValidateSource ' . $request->path() . " signature：" . $signature . " timestamp：" . $timestamp
            );
            if (
                $timestamp === false ||
                Carbon::now()->timestamp - $timestamp > ValidateSourceMiddleware::REQUEST_TIME_LIMIT
            ) {
                $forbidden = true;
            }
        } else {
            // @codingStandardsIgnoreLine
            $msg = '🔒 公共路由未传签名，已被拦截：' . PHP_EOL;
            $msg .= "```json" . PHP_EOL;
            $msg .= json_encode([
                'method' => $request->getMethod(),
                'uri' => $request->path(),
                'routeName' => $routeName,
                'userAgent' => $request->header('User-Agent'),
                'params' => $request->all(),
            ], JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
            $msg .= PHP_EOL . "```" . PHP_EOL;
            Helper::writeLog('temp', 'CommonApiValidateSourceError ' . $msg);
            Feishu::sendNotifyText($msg, Feishu::LEVEL_INFO, [
                Feishu::TAG_SIGN,
                Feishu::TAG_AUTH,
                Feishu::TAG_ROUTE,
            ]);
            $forbidden = true;
            // 设置响应头，标识未签名请求
            $headersSignatureMissing = $this->responseHeadersSignatureMissing;
            if ($userId) {
                $headersSignatureMissing['X-Firewall-User-ID'] = $userId;
            }
        }
        return $forbidden
            ? $this->response(
                [],
                Helper::trans('auth.common.unauthenticated'),
                401,
                $headersSignatureMissing ?? []
            )
            : $next($request);
    }
}
