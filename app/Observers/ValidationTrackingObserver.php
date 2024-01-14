<?php

namespace App\Observers;

use App\Exceptions\LogicException;
use App\Services\GeneralParameterValidation\GeneralParameterValidationParams;
use App\Services\Notify\Feishu;
use Illuminate\Support\Facades\Validator;

/**
 * 观察修改的模型，如果有 tracking_no 字段，就验证其格式
 */
class ValidationTrackingObserver
{
    public function creating($model)
    {
        $validator = Validator::make(
            $model->getAttributes(),
            GeneralParameterValidationParams::$validateTrackingNo['rule'], // tracking_no 通用验证
            GeneralParameterValidationParams::$validateTrackingNo['message'],
        );

        // 参数验证错误
        if ($validator->fails()) {
            // 短期内记录一下，排查下看看是否有正常的数据也被拦截了
            $className = get_class($model);
            $sendMsg = "模型： {$className} 创建数据tracking_no 参数验证错误，传递的值为：{$model->tracking_no}，验证后的错误信息为：{$validator->errors()->first()}";
            Feishu::sendNotifyText($sendMsg);
            // 友好返回错误信息
            throw new LogicException($validator->errors()->first());
        }
    }
}
