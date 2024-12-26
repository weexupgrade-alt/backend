<?php

namespace App\Http\Controllers\Api\V3\Strategy\Strategies;

interface ModifyStrategy
{
    // 请求处理
    public function modifyRequest(array $request): array;

    // 响应处理
    public function modifyResponse(array $response): array;
}
