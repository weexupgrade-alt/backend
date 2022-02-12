<?php

namespace App\Services\SingletonPool;

use Exception;

class BK_SingletonPoolService
{

    protected $pools = [];

    protected $poolInstance = [];

    /**
     * @param string $poolClassName
     * @return SingletonPoolAbstract
     */
    public function pool($poolClassName) {
        if(!isset($this->poolInstance[$poolClassName]) || !is_object($this->poolInstance[$poolClassName])) {
            $fullClassName = "\\App\\Services\\SingletonPool\\$poolClassName";
            $this->poolInstance[$poolClassName] = new $fullClassName;
        }
        return $this->poolInstance[$poolClassName];
    }

    public function getSingleton(SingletonPoolAbstract $pool, $singletonId) {
        if(!isset($this->pools[$pool->poolMapName]) || !is_array($this->pools[$pool->poolMapName])) {
            $this->pools[$pool->poolMapName] = [];
        }
        if(isset($this->pools[$pool->poolMapName][$singletonId])) {
            return $this->pools[$pool->poolMapName][$singletonId];
        }
        return null;
    }

    public function setSingleton(SingletonPoolAbstract $pool, $singletonId, $value) {
        if(!isset($this->pools[$pool->poolMapName]) || !is_array($this->pools[$pool->poolMapName])) {
            $this->pools[$pool->poolMapName] = [];
        }
        $this->pools[$pool->poolMapName][$singletonId] = $value;
    }

    public function init() {
        $this->clear();
    }

    public function clear() {
        foreach($this->pools as $key=>&$_p) {
            $_p = null;
            unset($this->pools[$key]);
        }
        $this->pools = null;
        unset($this->pools);
        $this->pools = [];

        foreach($this->poolInstance as $key=>&$_v) {
            $_v = null;
            unset($this->poolInstance[$key]);
        }
        $this->poolInstance = null;
        unset($this->poolInstance);
        $this->poolInstance = [];
    }
}
