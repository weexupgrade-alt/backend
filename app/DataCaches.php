<?php

namespace App;

use Illuminate\Database\Eloquent\Model;

class DataCaches extends Model
{
    protected $table = 'data_caches';
    protected $primaryKey = 'id';
    public $incrementing = false;
    protected $casts = [
        'version' => 'array',
    ];

    private static $tableFields = [
        'field1' => ['type'=>'text'],
        'field2' => ['type'=>'text'],
        'field3' => ['type'=>'jsonb'],
        'field4' => ['type'=>'jsonb'],
        'field5' => ['type'=>'jsonb'],
    ];

    // mapFieldNum=对应table的几个预留字段：field1，field2, etc.. 其中有不同的数据类型
    private static $types = [
        BulkOutboundOrder::class => [
            'name'=>'bulk_order',
            'fields' => [
                BulkOutboundOrder::CACHE_FIELD_TRACKINGS=>[
                    'mapFieldNum'=>1
                ],
                BulkOutboundOrder::CACHE_FIELD_COMMODITIES=>[
                    'mapFieldNum'=>3
                ],
            ]
        ],
    ];

    private static $pool = [];

    protected $type = null;

    private static function generateId($type, $typeId) {
        return self::$types[$type]['name'] . ':' . $typeId;
    }

    protected static function singleton($type, $typeId) {
        $id = self::generateId($type, $typeId);
        if(!isset(self::$pool[$id])) {
            $instance = DataCaches::findOrNew($id);
            if(!$instance->exists) {
                $instance->id = $id;
                $instance->version = [];
            }
            $instance->type = $type;
            self::$pool[$id] = $instance;
        }

        return self::$pool[$id];
    }

    /**
     * 标记某个字段需要更新缓存。同样的标记只写入一次。
     * @param $type
     * @param $typeId
     * @param $field
     * @param bool $markValue
     */
    public static function markForUpdate($type, $typeId, $field, $markValue=true) {
        $d = self::singleton($type, $typeId);
        if(!isset($d->version[$field]) || $markValue !== $d->version[$field]) {
            $versions = $d->version;
            $versions[$field] = $markValue;
            $d->version = $versions;
            $d->save();
            Helper::writeLog('cache_debug', 'DataCaches markForUpdate:'.$d->id .'|'.$field);
        }
    }

    /**
     * 获取某个字段的最新标记（用来判断是否需要更新缓存）。同时返回一个model单例（有需要时用来更新缓存）。
     * @param $type
     * @param $typeId
     * @param $field
     * @return array
     */
    public static function getMark($type, $typeId, $field) {
        $dataVersion = self::singleton($type, $typeId);
        $mark = null;
        if(isset($dataVersion->version[$field])) {
            $mark = $dataVersion->version[$field];
        }
        return [$dataVersion, $mark];
    }

    /** protected to prevent cloning */
    protected function __clone(){
    }

    /** protected to prevent instantiation from outside of the class */
    protected function __construct(){
        parent::__construct();
    }

    protected function tableField($field) {
        return 'field'.self::$types[$this->type]['fields'][$field]['mapFieldNum'];
    }

    public function updateCache($field, $cacheValue, $markValue=false) {
        $tableField = $this->tableField($field);
        $this->{$tableField} = $cacheValue;
        $versions = $this->version;
        $versions[$field] = $markValue;
        $this->version = $versions;
        $this->save();
        Helper::writeLog('cache_debug', 'DataCaches updated cache:'.$this->id .'|'.$field.'|'.json_encode($cacheValue));
    }

    public function getCache($field) {
        $tableField = $this->tableField($field);
        if(self::$tableFields[$tableField]['type'] == 'jsonb') {
            //强制使用到的字段才转换成数组
            if(!is_array($this->{$tableField})) {
                $this->{$tableField} = json_decode($this->{$tableField}, true);
            }
        }
        return $this->{$tableField};
    }
}
