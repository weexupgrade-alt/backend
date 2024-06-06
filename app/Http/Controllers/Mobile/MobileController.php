<?php

namespace App\Http\Controllers\Mobile;

use App\Http\Controllers\Controller;

class MobileController extends Controller
{
    public function getLatestVersion()
    {
        $config = config('mobile.releases.latest');

        return $this->response($config);
    }
}
