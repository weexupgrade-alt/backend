<?php

namespace App\Http\Controllers\Bulk;

use App\Http\Controllers\Controller;

class BaseController extends Controller
{
    public function __construct()
    {
        view()->share('menu', config('bulk_menu'));
    }
}
