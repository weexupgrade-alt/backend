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

    public static function singleton($type, $typeId) {
        $id = self::generateId($type, $typeId);
        if(!isset(self::$pool[$id])) {
            $instance = DataCaches::findOrNew($id);
            $instance->type = $type;
            self::$pool[$id] = $instance;
            info('singleton read'.$type.'|'.$typeId); //TODO 验证只会读一次，验证通过删除写日志的代码。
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
        if($markValue !== $d->version[$field]) {
            $d->version[$field] = $markValue;
            $d->save();
            info('markForUpdate', [$d]);   //TODO 验证只会写一次，验证通过删除写日志的代码。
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

    protected function getTableField($field) {
        return 'cache.'.self::$types[$this->type]['fields'][$field]['mapFieldNum'];
    }

    public function updateCache($field, $cacheValue, $markValue=false) {
        $tableField = $this->getTableField($field);
        $this->{$tableField} = $cacheValue;
        $this->version[$field] = $markValue;
        $this->save();
        Helper::writeLog('debug', 'DataCaches updated cache:'.$this->id .'|'.$field);
    }

    public function getCache($field) {
        $tableField = $this->getTableField($field);
        return $this->{$tableField};
    }
}
