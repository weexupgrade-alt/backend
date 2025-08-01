<?php

namespace App\Http\Controllers\Admin;

use App\Http\Requests\Admin\SettingController\IndexRequest;
use App\Setting;
use Illuminate\Http\Request;
use Input;

class SettingController extends BaseController
{
    public function index($key, IndexRequest $request)
    {
        \App\Helper::deprecatedLog('Setting::SettingController-index');
        $value = Setting::get($key);
        if ($value) {
            return $this->response(compact('value', 'key'));
        } else {
            return $this->response(compact('key'));
        }
    }

    public function store($key, Request $request)
    {
        \App\Helper::deprecatedLog('Setting::SettingController-store');
        $value = $request->input('value');
        Setting::set($key, $value);
        return $this->response();
    }
}
