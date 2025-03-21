<?php

namespace App;

use App\Services\Global\SingletonPool\PoolDataCaches;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

class DataCaches extends Model
{
    protected $table = 'data_caches';
    protected $primaryKey = 'id';
    public $incrementing = false;
    protected $casts = [
        'version' => 'array',
        'field3' => 'array',
        'field4' => 'array',
        'field5' => 'array',
    ];

    protected static $tableFields = [
        'field1' => ['type' => 'text'],
        'field2' => ['type' => 'text'],
        'field3' => ['type' => 'jsonb'],
        'field4' => ['type' => 'jsonb'],
        'field5' => ['type' => 'jsonb'],
        'field6' => ['type' => 'text'],
    ];

    protected static $types = [];

    protected static $doubleMarkList = [];

    protected $type = null;

    protected static function types()
    {
        if (empty(static::$types)) {
            static::$types = config('data_caches.types');
        }
        return static::$types;
    }

    protected static function generateId($type, $typeId)
    {
        return static::types()[$type]['name'] . ':' . $typeId;
    }

    protected static function singleton($type, $typeId)
    {
        if (!array_key_exists($type, static::types())) {
            throw new \Exception('No such type defined in DataCaches: ' . $type);
        }
        $id = static::generateId($type, $typeId);
        $sPool = PoolDataCaches::i();
        if (!$sPool->exists($id)) {
            $instance = DataCaches::findOrNew($id);
            if (!$instance->exists) {
                $instance->id = $id;
                $instance->version = [];
                $instance->type_name = static::types()[$type]['name'];
            }
            $instance->type = $type;
            $sPool->set($id, $instance);
        }

        return $sPool->get($id);
    }

    /**
     * 标记某个字段需要更新缓存。
     * @param $type string 接入的实体类型
     * @param $typeId mixed 该类实体的实体id
     * @param $field string 实体类中定义的缓存字段
     * @throws
     */
    public static function markForUpdate($type, $typeId, $field)
    {
        $markValue = true; //暂时只支持布尔值，有需要再改
        $d = static::singleton($type, $typeId);
        //同样的标记在一个进程内会写入两次：第一次更新通知（后续相同通知都不写入）、以及进程尾会自动再写入一次
        if (!isset($d->version[$field]) || $markValue !== $d->version[$field]) {
            $versions = $d->version;
            $versions[$field] = $markValue;
            $d->version = $versions;
            $d->save();

            if (true === $markValue) {
                if (!isset(static::$doubleMarkList[$d->id])) {
                    static::$doubleMarkList[$d->id] = [];
                }
                static::$doubleMarkList[$d->id][$field] = $markValue;
            }
            Helper::writeLog('cache_debug', 'DataCaches markForUpdate:' . $d->id . '|' . $field);
        }
    }

    /**
     * 防止进程中途mark被另一个进程冲掉（比如用户开了另一个浏览器tab来刷新列表），所以头尾双写。
     * 必须在进程的尾部调用。如果有子类继承了本类，那么必须也在进程尾部调用。
     */
    public static function doubleMarkAndClear()
    {
        if (!empty(static::$doubleMarkList)) {
            foreach (static::$doubleMarkList as $_id => $_v) {
                $model = DataCaches::find($_id); //绝不从单例读取，1是为了不覆盖中途其它进程的写入，2是此时单例池可能已经清空了！
                if (!$model) {
                    continue;
                }
                $versions = $model->version;
                foreach ($_v as $_field => $_markValue) {
                    $versions[$_field] = $_markValue;
                }
                $model->version = $versions;
                $model->save();
                Helper::writeLog('cache_debug', 'DataCaches doubleMark:' . $model->id . '|' . json_encode($_v));
            }
        }

        //清空静态池
        static::clear();
    }

    public static function clear()
    {
        static::$doubleMarkList = [];
        if (isset(static::$pool)) {
            static::$pool = [];
        }
    }

    /**
     * 获取某个字段是否需要更新缓存（false=不需要）。同时返回一个model单例（有需要时用来更新缓存）。
     * @param $type
     * @param $typeId
     * @param $field
     * @return array
     */
    public static function getRefreshFlag($type, $typeId, $field)
    {
        list($dataCache, $mark) = static::getMark($type, $typeId, $field);
        if (false === $mark) {
            return [$dataCache, false];
        }
        return [$dataCache, true];
    }

    /**
     * 获取某个字段的最新标记（用来判断是否需要更新缓存）。同时返回一个model单例（有需要时用来更新缓存）。
     * @param $type
     * @param $typeId
     * @param $field
     * @return array
     */
    protected static function getMark($type, $typeId, $field)
    {
        $dataVersion = static::singleton($type, $typeId);
        $mark = null;
        if (isset($dataVersion->version[$field])) {
            $mark = $dataVersion->version[$field];
        }
        return [$dataVersion, $mark];
    }

    /** protected to prevent cloning */
    protected function __clone()
    {
    }

    /** protected to prevent instantiation from outside of the class */
    protected function __construct()
    {
        parent::__construct();
    }

    protected function tableField($field)
    {
        return 'field' . static::types()[$this->type]['fields'][$field]['mapFieldNum'];
    }

    public function updateCache($field, $cacheValue, $markValue = false)
    {
        $tableField = $this->tableField($field);
        $this->{$tableField} = $cacheValue;
        $versions = $this->version;
        $versions[$field] = $markValue;
        $this->version = $versions;
        if (!$this->exists) {
            //是新增数据
            $lockKey = 'dataCaches_updateCache_' . $this->id;
            //锁住，避免并发更新
            $lock = Cache::lock($lockKey, 2);
            if ($lock->get()) {
                //查询是否存在，不存在才进行保存
                if (!$this->find($this->id)) {
                    $this->save();
                }
                $lock->release();
                Helper::writeLog('cache_debug', 'DataCaches updated cache:' . $this->id . '|' . $field . '|' . json_encode($cacheValue));
            } else {
                Helper::writeLog('cache_debug', 'DataCaches no update cache have been locked:' . $this->id . '|' . $field . '|' . json_encode($cacheValue));
            }
        } else {
            //更新
            $this->save();
        }
    }

    public function getCache($field)
    {
        $tableField = $this->tableField($field);
        if (static::$tableFields[$tableField]['type'] == 'jsonb') {
            //[现在应该是没有这个逻辑了，都cast了] 强制使用到的字段才转换成数组
            if (!is_array($this->{$tableField})) {
                $this->{$tableField} = json_decode($this->{$tableField}, true);
            }
        }
        return $this->{$tableField};
    }
}
