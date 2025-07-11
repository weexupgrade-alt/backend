<?php

namespace App\Observers;

use App\Exceptions\LogicException;
use App\Services\Global\Validation\GeneralParameterValidation\GeneralParameterValidationParams;
use App\Services\Internal\Notify\Feishu;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Validator;
use App\Helper;

/**
 * 观察修改的模型，如果有 tracking_no 字段，就验证其格式
 */
class ValidationTrackingObserver
{
    public function creating($model)
    {
        $validator = Validator::make(
            $model->getAttributes(),
            GeneralParameterValidationParams::validateTrackingNo()['rule'], // tracking_no 通用验证
            GeneralParameterValidationParams::validateTrackingNo()['message'],
        );

        // 参数验证错误
        if ($validator->fails()) {
            // 增加更详细的数据记录，
            $user = '命令行运行';
            $route = '没有路由信息';
            if (!app()->runningInConsole() && auth()->user()) {
                $user = auth()->user()->id;
                /** @var Route $route */
                $route = request()->route();
                $route = $route->getName();
            }
            // 短期内记录一下，排查下看看是否有正常的数据也被拦截了
            $className = get_class($model);
            $sendMsg = "用户：{$user} \n路由：{$route} \n模型： {$className} \n创建数据 tracking_no 参数验证错误，传递的值为：[{$model->tracking_no}]，验证后的错误信息为：{$validator->errors()->first()}";
            Feishu::sendNotifyText($sendMsg);
            // 友好返回错误信息
            throw new LogicException(Helper::trans("exceptions.common.message", [
                'message' => $validator->errors()->first()
            ]));
        }
    }
}
