<?php

namespace App\Http\Controllers\Admin;

use Illuminate\Http\Request;
use LogicException;

class BackendTaskController extends BaseController
{
    use \App\Http\Controllers\Traits\BackendTaskController;

    protected function currentUser()
    {
        return \Auth::guard('admin')->user();
    }
}
