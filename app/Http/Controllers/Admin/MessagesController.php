<?php

namespace App\Http\Controllers\Admin;

use Illuminate\Http\Request;
use App\Http\Controllers\Controller;

class MessagesController extends BaseController
{
    use \App\Http\Controllers\Traits\MessagesController;

    protected function currentUser()
    {
        return \Auth::guard('admin')->user();
    }

    protected function viewNamespace()
    {
        return 'admin.messages';
    }
}
