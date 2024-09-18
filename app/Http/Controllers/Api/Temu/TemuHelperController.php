<?php

namespace App\Http\Controllers\Api\Temu;

use App\Services\Temu\Tools\TemuTools;
use Illuminate\Http\Request;

class TemuHelperController extends TemuController
{
    public function makeSign(Request $request)
    {
        $request = $request->all();
        return TemuTools::makeSign($request);
    }


    public function test()
    {
        return 'test';
    }
}
