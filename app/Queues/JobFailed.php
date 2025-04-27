<?php

namespace App\Queues;

use App\Services\Internal\Notify\Feishu;
use Illuminate\Queue\MaxAttemptsExceededException;

class JobFailed
{
    /**
     * 检测异常是否属于超时或超限次数
     * @param \Throwable $e
     * @return bool
     */
    private static function checkIsTimeoutException(\Throwable $e): bool
    {
        if ($e instanceof MaxAttemptsExceededException) {
            return true;
        }
        return false;
    }

    /**
     *  告警通知
     * @param \Illuminate\Queue\Events\JobFailed $event
     * @return void
     */
    private static function warningNotify(\Illuminate\Queue\Events\JobFailed $event): void
    {
        $payload = $event->job->payload();
        $msg = [
            "队列job超限退出，已自动调用fail方法进行失败处理，退出的异常信息：" . $event->exception->getMessage(),
            "队列名：" . ($payload['displayName'] ?? ""),
            "payload数据:" . json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT),
        ];
        $msgText = implode("\n", $msg);
        Feishu::sendNotifyText($msgText, Feishu::LEVEL_WARN, [
            Feishu::TAG_TIMEOUT,
            Feishu::TAG_EXCEPTION,
        ]);
    }

    public static function queueFailing(\Illuminate\Queue\Events\JobFailed $event)
    {
        //检查是否属于超时或超限次数异常
        if (!self::checkIsTimeoutException($event->exception)) {
            return;
        }
        //发送通知
        self::warningNotify($event);
        //主动在触发一次fail，fail方法里有判断$this->isDeleted()为true才会调用成功，所以就算重复调用fail也没问题
        $event->job->fail($event->exception);

        return true;
    }
}
