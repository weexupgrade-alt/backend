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
                throw new LogicException(Helper::trans('api-token.handle.bearer-only'));
            }
        }

        if (!$token) {
            throw new LogicException(Helper::trans('api-token.handle.token-required'));
        }

        $user = \App\User::where('api_token', $token)->first();

        if (!$user) {
            throw new LogicException(Helper::trans('api-token.handle.invalid-token'));
        }

        if ($user->isDisabled()) {
            throw new LogicException(Helper::trans('api-token.handle.account-disabled'));
        }

        if (!in_array($user->id, $this->keepAliveUser) && $user->isLimited()) {
            throw new LogicException(Helper::trans('api-token.handle.unpaid-bill'));
        }

        if (!$user->confirmed_clause) {
            throw new LogicException(Helper::trans('api-token.handle.unconfirmed-clause'));
        }

        $request->setUserResolver(function () use ($user) {
            return $user;
        });

        $ip = Helper::getIp();
        Helper::WriteLog('zipto_api', "[API Token]" . $token . ", " . $user->id . ", " . $request->fullUrl() . ", " . $ip);

        return $next($request);
    }
}
