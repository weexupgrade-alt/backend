<?php

namespace App\Services\Notify;

class NotifyServer
{
    protected static $title = '';

    public static function sendInfo($message, $async = true)
    {
        $message = static::$title . "\n" . $message;
        static::send($message, $async);
    }

    public static function sendError($message, $async = true)
    {
        $message = str_limit($message, 3300);
        $message = static::$title . "<<----- ERROR! ----->> \n" . $message;
        static::send($message, $async);
    }

    protected static function send($message, $async)
    {
        if ($async) {
            dispatch(function () use ($message) {
                Feishu::sendNotifyText($message);
            });
        } else {
            Feishu::sendNotifyText($message);
        }
    }
}
