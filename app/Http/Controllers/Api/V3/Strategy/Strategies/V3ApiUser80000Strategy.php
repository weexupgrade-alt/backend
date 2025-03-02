<?php

namespace App\Http\Controllers\Api\V3\Strategy\Strategies;

class V3ApiUser80000Strategy implements ModifyStrategy
{
    public function modifyRequest(array $request): array
    {
//        $response['test_strategies'] = 'response_test';
        return $request; // 确保返回数组
    }

    public function modifyResponse($response): array
    {
//        $response['test_strategies'] = 'response_test';
        return $response; // 确保返回数组
    }
}
