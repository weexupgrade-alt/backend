<?php

namespace App\Http\Controllers\Api\V3\Strategy\Strategies;

class V3ApiUser80000Strategy implements ModifyStrategy
{
    public function modifyRequest(array $request): array
    {
        $request['test_strategies'] = 'request_test';
        return $request; // 默认不修改
    }

    public function modifyResponse(array $response): array
    {
        $response['test_strategies'] = 'response_test';
        return $response; // 默认不修改
    }
}
