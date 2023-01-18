<?php

namespace App\Http\Middleware;

use App\Exceptions\LogicException;
use App\Helper;
use Closure;

class ApiTokenMiddleware
{
    protected $keepAliveUser = [];

    public function handle($request, Closure $next)
    {
        $authHeader = $request->header('authorization');
        $token = null;

        if ($authHeader) {
            $tokens = explode(' ', $authHeader);
            if (isset($tokens[1])) {
                $token = $tokens[1];
            }
            if ($token && $tokens[0] != 'Bearer') {
                throw new LogicException('仅支持 Bearer token 鉴权,请检查');
            }
        }

        if (!$token) {
            throw new LogicException('Token 必须填写');
        }

        $user = \App\User::where('api_token', $token)->first();

        if (!$user) {
            throw new LogicException('Token 无效');
        }

        if ($user->isDisabled()) {
            throw new LogicException('账户已禁用');
        }

        if (!in_array($user->id, $this->keepAliveUser) && $user->isLimited()) {
            throw new LogicException('您有未付账单，请及时续费');
        }

        if (!$user->confirmed_clause) {
            throw new LogicException('您还未确认用户协议，请先确认');
        }

        $request->setUserResolver(function () use ($user) {
            return $user;
        });

        $ip = Helper::getIp();
        Helper::WriteLog('zipto_api', "[API Token]" . $token . ", " . $user->id . ", " . $request->fullUrl() . ", " . $ip);

        return $next($request);
    }
}
