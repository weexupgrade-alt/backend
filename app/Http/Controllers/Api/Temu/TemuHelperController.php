<?php

namespace App\Http\Controllers\Api\Temu;

use App\Services\Business\ThirdpartyLogicServices\Temu\Service\Tools\TemuTools;
use Illuminate\Http\Request;

class TemuHelperController extends TemuController
{
    public function makeSign(Request $request)
    {
        $request = json_decode($request->getContent(), true);
        return TemuTools::makeSign($request);
    }


    public function test()
    {
        return 'test';
    }
}
