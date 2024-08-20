<?php

namespace App\Http\Controllers\Api\Temu;

class AuthorizationController extends TemuController
{
    /**
     * @desc 1.2 授权信息检测接口
     * bg.certified.warehouse.token.verify
     * @return array
     */
    public function tokenVerify()
    {
        // 到这一步经过中间件 验证签名 验证token 通过
        return [
            'success' => true,
            'serverTime' => time(),
            'errorCode' => 0,
            'errorMsg' => '',
            'result' => [
                'valid' => true
            ]
        ];
    }

}
