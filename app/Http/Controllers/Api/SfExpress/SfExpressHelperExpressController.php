<?php

namespace App\Http\Controllers\Api\SfExpress;

use App\Services\Business\ThirdpartyLogicServices\Service\SfExpress\Tools\SfTools;
use Illuminate\Http\Request;

class SfExpressHelperExpressController extends SfExpressController
{
    public function makeSign(Request $request)
    {
        $request = $request->getContent();
        return SfTools::makeSign('<order></order>');
    }

    public function test()
    {
        return 'sf test';
    }
}
