<?php

namespace App\Services\Notify;

class NotifyServer
{
    protected static $title = '';

    public static function sendInfo($message, $async = true)
    {
        $message = static::$title . "\n" . $message;
        static::send($message, $async, 'info');
    }

    public static function sendError($message, $async = true)
    {
        $message = str_limit($message, 3300);
        $message = static::$title . "<<----- ERROR! ----->> \n" . $message;
        static::send($message, $async, 'error');
    }

    protected static function send($message, $async, $level)
    {
        if ($async) {
            dispatch(function () use ($level, $message) {
                Feishu::sendNotifyText($message, $level, []);
            });
        } else {
            Feishu::sendNotifyText($message, $level, []);
        }
    }
}
