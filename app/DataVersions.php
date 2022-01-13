<?php

namespace App;

use Illuminate\Database\Eloquent\Model;

class DataVersions extends Model
{
    protected $table = 'data_versions';
    protected $primaryKey = 'id';
    public $incrementing = false;
    protected $casts = [
        'version' => 'array',
    ];

    private static $types = [
        BulkOutboundOrder::class => [
            'name'=>'bulk_order',
        ],
    ];

    private static $pool = [];

    public static function generateId($type, $typeId) {
        return self::$types[$type]['name'] . ':' . $typeId;
    }

    public static function markForUpdate($type, $typeId, $versionField, $markValue=true) {
        $id = self::generateId($type, $typeId);
        if(!isset(self::$pool[$id]) || true !== self::$pool[$id]) {
            $d = DataVersions::findOrNew($id);
            $d->version[$versionField] = $markValue;
            $d->save();
            info('markForUpdate', [$d]);   //TODO 验证只会写一次，验证通过删除写日志的代码。
            self::$pool[$id] = true;
        }
    }

    public static function getMark($type, $typeId, $versionField) {
        $dataVersion = DataVersions::findOrNew(self::generateId($type, $typeId));
        $mark = null;
        if($dataVersion && isset($dataVersion->version[$versionField])) {
            $mark = $dataVersion->version[$versionField];
        }
        return [$dataVersion, $mark];
    }

    public function markUpdated($versionField, $markValue=false) {
        $this->version[$versionField] = $markValue;
        $this->save();
    }
}
