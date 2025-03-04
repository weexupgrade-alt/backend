<?php

namespace App\Http\Controllers\Api\V3\Strategy\Strategies;

class V3ApiUserSetStrategy implements ModifyStrategy
{
    public function modifyRequest(array $request): array
    {
//        $request['test_strategies2'] = 'request_test';
        return $request; // 默认不修改
    }

    public function modifyResponse($response)
    {
//        $response['test_strategies2'] = 'response_test2';
        return $response; // 默认不修改
    }
}
