<?php

namespace App\Traits;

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
        $reserve = config('robot_tote_label')['reserve'];
        if (self::configMatching($reserve, $barcode)) {
            throw new LogicException("商品条码{$barcode}已经被占用");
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
            'event_info'    => '',
            'request_id'    => $data['RequestId'],
            'originator'    => $originator,
            'meta'          => $data,
        ]);

        return $hybridPickingOrderJobEventLog->id;
    }
}
