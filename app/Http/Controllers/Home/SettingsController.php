<?php

namespace App\Http\Controllers\Home;

use Illuminate\Http\Request;

class SettingsController extends BaseController
{
    public function index()
    {
        return view('home.settings.index', ['user' => \Auth::user()]);
    }

    public function store(Request $request)
    {
        $balanceLowerThan = $request->input('balance_lower_than');
        $user = \Auth::user();
        $user->balance_lower_than = $balanceLowerThan;
        $user->save();

        return $this->response();
    }

}
