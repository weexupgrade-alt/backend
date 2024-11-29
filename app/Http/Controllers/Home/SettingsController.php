<?php

namespace App\Http\Controllers\Home;

use App\Helper;
use App\MwsAccount;
use Illuminate\Http\Request;
use App\Http\Controllers\Controller;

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
