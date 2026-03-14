<?php

namespace App\Traits;

use App\Helper;
use App\Models\HybridPickingOrderJob;
use App\Models\HybridPickingOrderJobEventLog;
use Godruoyi\Snowflake\LaravelSequenceResolver;
use Godruoyi\Snowflake\Snowflake;
use Illuminate\Contracts\Container\BindingResolutionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use LogicException;
use Psr\Container\NotFoundExceptionInterface;
use Psr\Container\ContainerExceptionInterface;

trait HybridPickingTrait
{
    public static function configMatching($config, $string)
    {
        foreach ($config as $regex) {
            if (Str::of($string)->test($regex)) {
                return true;
            }
        }
        return false;
    }
    public static function checkBarcodeIsReserve($barcode)
    {
        // 混合拣货服务与机器人共用料箱配置
        $reserve = config('hybrid_tote')['reserve'];
        if (self::configMatching($reserve, $barcode)) {
            throw new LogicException(Helper::trans('robot.check-barcode-is-reserve.barcode-reserved', [
                'barcode' => $barcode
            ]));
        }
    }

    /**
     * 生成请求ID
     * @return string
     * @throws BindingResolutionException
     * @throws NotFoundExceptionInterface
     * @throws ContainerExceptionInterface
     */
    public static function createRequestId()
    {
        $snowflake = new Snowflake(config('snowflake.datacenter_id'), config('snowflake.worker_id'));
        $snowflake->setSequenceResolver(new LaravelSequenceResolver(Cache::store('redis')));
        return $snowflake->id();
    }

    /**
     * 创建 HybridPickingOrderJobEventLog
     * @param array $data 事件信息
     * 应当包含以下字段：
     * JobId: 作业ID,
     * EventType: 事件类型,
     * RequestId: 请求ID,
     * 其他字段根据实际情况添加
     * @param string $originator 事件来源，默认为 'ZIPTO'
     * @return mixed OutboundOrderJobEventLogId
     */
    public static function createEventLog(array $data, $originator = 'ZIPTO')
    {
        $hybridPickingOrderJobEventLog = HybridPickingOrderJobEventLog::create([
            'jobable_id'    => $data['JobId'],
            'jobable_type'  => HybridPickingOrderJob::class,
            'event_name'    => $data['EventType'],
            'event_info'    => $data['EventInfo'] ?? '',
            'request_id'    => $data['RequestId'],
            'originator'    => $originator,
            'meta'          => $data,
        ]);

        return $hybridPickingOrderJobEventLog->id;
    }

    /**
     * 写入混合拣货回调日志
     * @param array $callbackData
     * @param string $jobType
     * @param string $eventResult
     * @return mixed
     * @throws BindingResolutionException
     */
    public static function callBackLog(array $callbackData, string $jobType, string $eventResult = '')
    {
        // 往日志文件写入请求日志
        Helper::WriteLog(
            'hybrid-picking-callback',
            [
                'request_name' => $jobType,
                'data' => $callbackData,
            ]
        );

        // 往数据库写入请求日志
        if (HybridPickingOrderJob::class == $jobType) {
            $hybridPickingOrderJobEventLog = HybridPickingOrderJobEventLog::create([
                'jobable_id'       => $callbackData['JobId'] ?? 0,
                'jobable_type'     => $jobType,
                'event_name'       => $callbackData['EventType'] ?? '',
                'event_info'       => $callbackData['EventInfo'] ?? '',
                'request_id'       => $callbackData['RequestId'] ?? null,
                'originator'       => 'WAREHOUSE',
                'meta'             => $callbackData,
                'event_result'     => $eventResult,
                'is_exception'     => $callbackData['IsException'] ?? false,
                'exception_code'   => $callbackData['ExceptionCode'] ?? '',
                'exception_reason' => $callbackData['ExceptionReason'] ?? '',
            ]);
        }

        return $hybridPickingOrderJobEventLog ?? null;
    }
}
