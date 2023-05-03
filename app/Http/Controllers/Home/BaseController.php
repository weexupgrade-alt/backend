<?php

namespace App\Http\Controllers\Home;

use App\Http\Controllers\Controller;
use Auth;

class BaseController extends Controller
{
    protected $user;

    public function __construct()
    {
        view()->share('menu', config('user_menu'));

        $this->middleware(['auth.guard:web', function ($request, $next) {
            view()->share('menu', config('user_menu'));
            $this->user = Auth::user();
            return $next($request);
        }]);
    }
}
