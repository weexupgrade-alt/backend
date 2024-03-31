<?php

namespace App\Http\Controllers\Admin;

use App\Http\Requests\Admin\SettingController\IndexRequest;
use App\Setting;
use Illuminate\Http\Request;
use App\Http\Requests;
use App\Http\Controllers\Controller;
use Input;

class SettingController extends BaseController
{
    public function index($key, IndexRequest $request)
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
