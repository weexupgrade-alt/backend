<?php

namespace App\Services\SingletonPool;

use App\DataCaches;
use App\Helper;
use Exception;

abstract class SingletonPoolAbstract
{
    protected $poolService;

    public $poolMapName = '';

    protected $poolData = [];

    final public function __construct(SingletonPoolService $poolService)
    {
        if(true !== $poolService->isConstructedAsSingleton) throw new \Exception('invalid construct.');
        Helper::writeLog('singleton_debug', static::class.' construct.'.' |'.$poolService->sid);
        $this->poolService = $poolService;
        $this->poolMapName = static::class;
    }

    final protected function __clone(){
    }

    /*public function get($singletonId) {
        return $this->poolService->getSingleton($this, $singletonId);
    }

    public function set($singletonId, $value) {
        $this->poolService->setSingleton($this, $singletonId, $value);
    }*/

    public function get($singletonId) {
        if(isset($this->poolData[$singletonId])) {
            Helper::writeLog('singleton_debug', static::class.' get:'.$singletonId.' |'.$this->poolService->sid);
            return $this->poolData[$singletonId];
        }
        return null;
    }

    public function set($singletonId, $value) {
        Helper::writeLog('singleton_debug', static::class.' set:'.$singletonId.' |'.$this->poolService->sid);
        $errMsg = $this->verifySet($value);
        if(null !== $errMsg) {
            throw new \Exception('Singleton set failed: '.(string)$errMsg);
        }
        $this->poolData[$singletonId] = $value;
    }

    abstract protected function verifySet($value) :?string;

    protected function verifyClass($validClass, $inputValue) {
        $errMsg = null;
        $inputClass = get_class($inputValue);
        if($validClass !== $inputClass) {
            $errMsg = 'only accept '.$validClass.'. now input |'.$inputClass;
        }
        return $errMsg;
    }

    public function delete($singletonId) {
        unset($this->poolData[$singletonId]);
    }

    final public function clear() {
        Helper::writeLog('singleton_debug', static::class.' clear.'.' |'.$this->poolService->sid);
        Helper::logTest('singleton_debug SERVICE clearing data:', $this->poolData); //TODO 上线前务必删除
        $this->poolData = null;
        unset($this->poolData);
        $this->poolData = [];
        $this->afterClear();
    }

    protected function afterClear() {
        //一般没啥事
    }
}
