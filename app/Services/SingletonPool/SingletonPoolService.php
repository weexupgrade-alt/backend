<?php

namespace App\Services\SingletonPool;

use App\Helper;
use Exception;

final class SingletonPoolService
{
    public $sid;

    /**
     * @param $poolClassName
     * @return SingletonPoolAbstract
     */
    public static function pool($poolClassName) {
        return app(SingletonPoolService::class)->getPool($poolClassName);
    }

    protected $poolInstance = [];

    public function __construct()
    {
        $this->sid = uniqid("", true);
        Helper::writeLog('singleton_debug', 'SERVICE construct.'.$this->sid);
        $this->init();
    }

    final protected function __clone(){
    }

    public function init() {
        Helper::writeLog('singleton_debug', 'SERVICE init.'.$this->sid);
        $this->clear();
    }

    /**
     * @param string $poolClassName
     * @return SingletonPoolAbstract
     */
    public function getPool($poolClassName) {
        if(!isset($this->poolInstance[$poolClassName]) || !is_object($this->poolInstance[$poolClassName])) {
            $fullClassName = "\\App\\Services\\SingletonPool\\$poolClassName";
            $this->poolInstance[$poolClassName] = new $fullClassName($this);
            Helper::writeLog('singleton_debug', 'SERVICE add pool : '.$fullClassName.' |'.$this->sid);
        }
        return $this->poolInstance[$poolClassName];
    }

    public function clear() {
        Helper::writeLog('singleton_debug', 'SERVICE clear.'.$this->sid);
        foreach($this->poolInstance as $key=>&$_v) {
            $_v->clear();
            $_v = null;
            unset($this->poolInstance[$key]);
        }
        $this->poolInstance = null;
        unset($this->poolInstance);
        $this->poolInstance = [];
    }
}
