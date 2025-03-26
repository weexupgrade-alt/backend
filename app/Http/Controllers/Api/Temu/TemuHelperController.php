<?php

namespace App\Http\Controllers\Api\Temu;

use App\Console\Commands\Sys\Tiktok\PullOrders;
use App\Services\Temu\Tools\TemuTools;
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
        $pull = new PullOrders();
        $pull->handle();
        return 'test';
    }
}
