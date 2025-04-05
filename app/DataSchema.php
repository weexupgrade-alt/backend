<?php

namespace App;

use App\Services\Global\SingletonPool\PoolDataSchemaColumnListing;
use Illuminate\Database\Eloquent\Model;

class DataSchema
{
    public static function hasColumn(Model $model, $column, $getFromPool = false)
    {
        return in_array(
            strtolower($column),
            array_map('strtolower', static::getColumnListing($model, $getFromPool))
        );
    }

    public static function getColumnListing(Model $model, $getFromPool = false)
    {
        $table = $model->getTable();
        if ($getFromPool) {
            $id = get_class($model) . '_' . $table;
            $sPool = PoolDataSchemaColumnListing::i();
            if (!$sPool->exists($id)) {
                $sPool->set($id, $model->getConnection()->getSchemaBuilder()->getColumnListing($table));
            }
            return $sPool->get($id);
        } else {
            return $model->getConnection()->getSchemaBuilder()->getColumnListing($table);
        }
    }
}
