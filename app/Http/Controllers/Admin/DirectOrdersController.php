<?php

namespace App\Http\Controllers\Admin;

use Illuminate\Http\Request;
use App\Http\Controllers\Controller;
use App\DirectOrder;

class DirectOrdersController extends BaseController
{
    public function show($id)
    {
        $order = DirectOrder::withTrashed()->with('items.commodity')->find($id);
        
        $this->response(compact('order'));
    }
}
