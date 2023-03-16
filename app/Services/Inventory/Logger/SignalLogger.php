<?php

namespace App\Services\Inventory\Logger;

abstract class SignalLogger
{

    protected static self $instance;


    protected function __construct()
    {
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
