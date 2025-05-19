<?php

namespace App\Http\Controllers\Api\Temu;

use App\Helper;
use App\Http\Requests\Temu\CooperationController\CooperationCreateRequest;
use App\Models\Temu\TemuCooperationTrace;
use App\Services\Business\Notify\TemuNotify;
use App\Services\Business\ThirdpartyLogicServices\Service\Temu\Tools\TemuTools;
use Throwable;

class CooperationController extends TemuController
{
    /**
     * @desc 10.1 合作意向推送接口
     * bg.certified.warehouse.cooperation.create
     * @param CooperationCreateRequest $request
     * @return array
     */
    public function cooperationCreate(CooperationCreateRequest $request)
    {
        $data = $request->all();

        // 幂等性校验
        $temuIntentionTrace = TemuCooperationTrace::where('intention_trace_sn', $data['intentionTraceSn'])->first();
        if ($temuIntentionTrace) {
            return [
                'success' => true,
                'errorCode' => 0,
                'errorMsg' => '',
                'result' => ['intentionTraceSn' => $temuIntentionTrace->intention_trace_sn],
                'serverTime' => time()
            ];
        }

        // 业务逻辑
        try {
            // 对加密字段进行解密
            $data['contactName'] = TemuTools::decryption($data['contactName']);
            $data['contactPhone'] = TemuTools::decryption($data['contactPhone']);

            // 保存意向跟踪
            $temuIntentionTrace = TemuCooperationTrace::create(Helper::arrayKeyToSnake($data));

            return [
                'success' => true,
                'errorCode' => 0,
                'errorMsg' => '',
                'result' => ['intentionTraceSn' => $temuIntentionTrace->intention_trace_sn],
                'serverTime' => time()
            ];
        } catch (Throwable $e) {
            TemuNotify::responseError(self::COOPERATION_CREATE_ERROR['msg'] . ':' . $e->getMessage(), $e);
            return [
                'success' => false,
                'errorCode' => self::COOPERATION_CREATE_ERROR['code'],
                'errorMsg' => self::COOPERATION_CREATE_ERROR['msg'],
                'result' => [],
                'serverTime' => time()
            ];
        }
    }
}
