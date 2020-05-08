<?php

namespace App\Http\Controllers\ReturnPlan;

use App\Http\Controllers\Controller;

class BaseController extends Controller
{
    public function __construct()
    {
        view()->share('menu', config('return_menu'));
    }
}
