<?php

namespace App\Services\Inventory\Logger;

use App\Helper;

/**
 * @deprecated 大宗小包合并进行废弃大宗所有出入库文件。统一使用小包库日志记录类
 */
abstract class SignalLogger
{
    protected static self $instance;


    protected function __construct()
    {
        Helper::deprecatedLog('SignalLogger');
        $this->init();
    }

    /**
     * @return mixed|static
     */
    public static function getInstance()
    {
        if (empty(self::$instance)) {
            self::$instance = new (get_called_class());
        }
        return self::$instance;
    }

    abstract public function init();

    protected function __clone(): void
    {
    }
}
