<?php

namespace App\Http\Controllers\Api\V3\Strategy\Strategies;

class V3ApiDefaultStrategy implements ModifyStrategy
{
    public function modifyRequest(array $request): array
    {
        return $request; // 默认不修改
    }

    public function modifyResponse(array $response): array
    {
        return $response; // 默认不修改
    }
}
