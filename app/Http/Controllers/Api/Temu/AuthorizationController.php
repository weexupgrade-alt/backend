<?php

namespace App\Http\Controllers\Api\Temu;

use App\Models\TemuSkuMap;
use App\Services\Business\ThirdpartyLogicServices\Service\Temu\Tools\TemuTools;
use Illuminate\Http\Request;

class AuthorizationController extends TemuController
{
    /**
     * @desc 1.2 授权信息检测接口
     * bg.certified.warehouse.token.verify
     * @param Request $request
     * @return array
     */
    public function tokenVerify(Request $request): array
    {
        $cwAccessToken = $request->input('cwAccessToken');

        if (!$cwAccessToken) {
            return [
                'success' => true,
                'serverTime' => time(),
                'errorCode' => self::NOT_FOUND_TOKEN['code'],
                'errorMsg' => self::NOT_FOUND_TOKEN['msg'],
                'result' => [
                    'valid' => false
                ]
            ];
        }

        $check = TemuTools::checkToken($cwAccessToken);
        if (!$check['auth']) {
            return [
                'success' => true,
                'serverTime' => time(),
                'errorCode' => self::AUTH_FAILED['code'],
                'errorMsg' => $check['message'],
                'result' => [
                    'valid' => false
                ]
            ];
        }

        $decoded = $check['data'];

        $userId = $decoded->data->user_id;

        // 检查是不是temu用户
        $temuUser = TemuSkuMap::where('user_id', $userId)->where('cw_access_token', $cwAccessToken)->first();
        if (!$temuUser) {
            return [
                'success' => true,
                'serverTime' => time(),
                'errorCode' => self::UNAUTHORIZED_TEMU_USER['code'],
                'errorMsg' => self::UNAUTHORIZED_TEMU_USER['msg'],
                'result' => [
                    'valid' => false
                ]
            ];
        }

        // 检查 cwAccessToken 和 cwCustomCode 是否匹配
        if ($request->input('cwCustomCode') && $temuUser->cw_custom_code !== $request->input('cwCustomCode')) {
            return [
                'success' => true,
                'serverTime' => time(),
                'errorCode' => self::WRONG_CUSTOM_CODE['code'],
                'errorMsg' => self::WRONG_CUSTOM_CODE['msg'],
                'result' => [
                    'valid' => false
                ]
            ];
        }

        // 到这一步经过 验证签名 验证token 通过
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
