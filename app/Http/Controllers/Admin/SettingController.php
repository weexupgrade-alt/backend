<?php

namespace App\Http\Controllers\Admin;

use App\Setting;
use Illuminate\Http\Request;

use App\Http\Requests;
use App\Http\Controllers\Controller;

use Input;

class SettingController extends BaseController
{
    public function index($key)
    {
        $value = Setting::get($key);
        if ($value) {
            return $this->response(compact('value', 'key'));
        } else {
            return $this->response(compact('key'));
        }
    }

    public function store($key, Request $request)
    {
        $value = $request->input('value');
        Setting::set($key, $value);
        return $this->response();
    }
}
