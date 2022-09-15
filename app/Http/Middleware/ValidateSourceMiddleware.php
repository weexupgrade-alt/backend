<?php

namespace App\Http\Middleware;

use App\Http\Controllers\Traits\ResponseJSON;
use Carbon\Carbon;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Auth;
use Illuminate\Support\Facades\Log;

// 验证请求来源
class ValidateSourceMiddleware
{
    use ResponseJSON;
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
            $decryptData = json_decode(Crypt::decryptString($signature));
            $timestamp = $decryptData['timestamp'];
            if (Carbon::now()->timestamp -$timestamp > 60) {
                return $this->response([], 'Forbidden ', 403);
            }
        } else {
            return $this->response([], 'Forbidden ', 403);
        }
        return $next($request);
    }
}
