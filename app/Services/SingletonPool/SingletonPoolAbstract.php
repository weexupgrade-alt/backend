<?php

namespace App\Services\SingletonPool;

use App\DataCaches;
use App\Helper;
use Exception;

abstract class SingletonPoolAbstract
{
    protected $poolService;

    //public $poolMapName = '';

    protected $poolData = [];

    final public function __construct(SingletonPoolService $poolService)
    {
        if(true !== $poolService->isConstructedAsSingleton) throw new \Exception('invalid construct.');
        Helper::writeLog('singleton_debug', static::class.' construct.'.' |'.$poolService->sid);
        $this->poolService = $poolService;
        //$this->poolMapName = static::class;
    }

    final protected function __clone(){
    }

    /*public function get($singletonId) {
        return $this->poolService->getSingleton($this, $singletonId);
    }

    public function set($singletonId, $value) {
        $this->poolService->setSingleton($this, $singletonId, $value);
    }*/

    final public function exists($singletonId) {
        if(array_key_exists($singletonId, $this->poolData)) {
            return true;
        }
        return false;
    }

    final public function get($singletonId) {
        if($this->exists($singletonId)) {
            Helper::writeLog('singleton_debug', static::class.' get:'.$singletonId.' |'.$this->poolService->sid);
            return $this->poolData[$singletonId];
        }
        return null;
    }

    final public function set($singletonId, $value) {
        Helper::writeLog('singleton_debug', static::class.' set:'.$singletonId.' |'.$this->poolService->sid);
        $errMsg = $this->verifySetting($value);
        if(null !== $errMsg) {
            throw new \Exception('Singleton set failed: '.(string)$errMsg);
        }
        $this->poolData[$singletonId] = $value;
    }

    abstract protected function verifySetting($value) :?string;

    protected function verifyClass($validClass, $inputValue) {
        $errMsg = null;
        $inputClass = get_class($inputValue);
        if($validClass !== $inputClass) {
            $errMsg = 'Only accept '.$validClass.'. now input | '.$inputClass;
        }
        return $errMsg;
    }

    public function delete($singletonId) {
        $this->poolData[$singletonId] = null;
        unset($this->poolData[$singletonId]);
    }

    final public function clear() {
        Helper::logTest('singleton_debug SERVICE clearing data:', array_keys($this->poolData)); //TODO 上线前务必删除

        $this->poolData = null;
        unset($this->poolData);
        $this->poolData = [];
        Helper::writeLog('singleton_debug', static::class.' cleared.'.' | '.$this->poolService->sid);

        $this->afterClear();
    }

    protected function afterClear() {
        //一般没啥事
    }
}
