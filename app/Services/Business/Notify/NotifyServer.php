<?php

namespace App\Services\Business\Notify;

use App\Services\Internal\Notify\Feishu;

class NotifyServer
{
    protected static $title = '';

    public static function sendInfo($message, $tags, $level = 'info', $async = true)
    {
        $message = static::$title . "\n" . $message;
        static::send($message, $async, $level, $tags);
    }

    public static function sendError($message, $tags, $level = 'error', $async = true)
    {
        $message = str_limit($message, 3300);
        $message = static::$title . "<<----- ERROR! ----->> \n" . $message;
        static::send($message, $async, $level, $tags);
    }

    protected static function send($message, $async, $level, $tags)
    {
        if ($async) {
            dispatch(function () use ($tags, $level, $message) {
                Feishu::sendNotifyText($message, $level, $tags);
            });
        } else {
            Feishu::sendNotifyText($message, $level, $tags);
        }
    }
}
