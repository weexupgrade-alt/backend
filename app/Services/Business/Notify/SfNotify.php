<?php

namespace App\Services\Business\Notify;

use App\Services\Internal\Notify\Feishu;
use Illuminate\Http\Client\ConnectionException;
use Throwable;

class SfNotify extends NotifyServer
{
    protected static string $pushError = '【sf-zipto推送变更信息异常】';


    /**
     * @desc 发送推送异常通知
     *
     * @param                  $content
     * @param  Throwable       $e
     * @param  string          $level
     *
     * @return void
     */
    public static function pushError($content, Throwable $e, string $level = Feishu::LEVEL_ERROR): void
    {
        $msg = self::$pushError . "\n" . $content;
        self::sendInfo($msg, [$e instanceof ConnectionException ? Feishu::TAG_SF_ZIPTO_PUSH_TIME_OUT : Feishu::TAG_SF_ZIPTO_PUSH], $level);
    }
}
