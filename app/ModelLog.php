<?php

namespace App;

use Illuminate\Database\Eloquent\Model;

class ModelLog extends Model
{
     // 大宗出库
     const CHANGE_METHOD_BULK_OUTBOUND_ORDER = 'bulk-outbound-order';
     //大转小
     const CHANGE_METHOD_TO_COMMON_COMMODITY = 'change-to-common-commodity';
     // 大宗头程上架
     const CHANGE_METHOD_BULK_WARE_HOUSE_ENTRY = 'bulk-warehouse-entry';

    protected $casts = [
        'meta' => 'array',
    ];

    public function logable()
    {
        return $this->morphTo();
    }

    public static function build($params)
    {
        $log = new self();

        foreach($params AS $key => $val) {
            $log->$key = $val;
        }
        return $log;
    }

    public function getTypeAttribute()
    {
        if (!isset($this->attributes['type'])) {
            return null;
        }

        if (in_array($this->attributes['type'], ['fba', 'vc', 've'])) {
            return strtoupper($this->attributes['type']);
        }

        if ($this->attributes['type'] == 'wayfair') {
            return 'Wayfair';
        }
        return $this->attributes['type'];
    }
}
