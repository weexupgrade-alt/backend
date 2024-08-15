<?php

namespace App\Http\Controllers\Api\Temu;

use App\Helper;
use App\Models\Temu\TemuCooperationTrace;
use App\Services\Temu\Tools\TemuTools;
use Illuminate\Http\Request;

class CooperationController extends TemuController
{
    /**
     * @desc 10.1 合作意向推送接口
     * @param Request $request
     * @return array
     */
    public function cooperationCreate(Request $request)
    {
        $data = $request->all();

        // 校验签名
        if (!TemuTools::checkSign($data)) {
            $return = [
                'success' => false,
                'errorCode' => 1,
                'errorMsg' => 'Sign error',
                'result' => [],
                'serverTime' => time()
            ];
            $return['sign'] = TemuTools::makeSign($return);
            return $return;
        }

        // 幂等性校验
        $temuIntentionTrace = TemuCooperationTrace::where('intention_trace_sn', $data['intentionTraceSn'])->first();
        if ($temuIntentionTrace) {
            $return = [
                'success' => true,
                'errorCode' => 0,
                'errorMsg' => '',
                'result' => ['intentionTraceSn' => $temuIntentionTrace->intention_trace_sn],
                'serverTime' => time()
            ];
            $return['sign'] = TemuTools::makeSign($return);
            return $return;
        }

        try {
            // 对加密字段进行解密
            $data['contactName'] = TemuTools::decryption($data['contactName']);
            $data['contactPhone'] = TemuTools::decryption($data['contactPhone']);

            // 保存意向跟踪
            $temuIntentionTrace = TemuCooperationTrace::create(Helper::arrayKeyToSnake($data));

            $return = [
                'success' => true,
                'errorCode' => 0,
                'errorMsg' => '',
                'result' => ['intentionTraceSn' => $temuIntentionTrace->intention_trace_sn],
                'serverTime' => time()
            ];
            $return['sign'] = TemuTools::makeSign($return);
            $temuIntentionTrace->runEvent('create');
            return $return;
        } catch (\Exception $e) {
            $return = [
                'success' => false,
                'errorCode' => 2,
                'errorMsg' => $e->getMessage(),
                'result' => [],
                'serverTime' => time()
            ];
            $return['sign'] = TemuTools::makeSign($return);
            return $return;
        }
    }
}
