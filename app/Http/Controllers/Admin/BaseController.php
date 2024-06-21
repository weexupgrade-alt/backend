<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Traits\ChainQuerySearch;

class BaseController extends Controller
{
    use ChainQuerySearch;

    public function __construct()
    {
    }

    public function isBulkRoute()
    {
        $routeName = request()->route()->getName();
        return str_contains($routeName, 'bulk');
    }
}
