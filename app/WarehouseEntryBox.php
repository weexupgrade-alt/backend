<?php

namespace App;

use App\Services\DataType\Observers\CreateDataTypeObserver;
use App\Services\DataType\Scopes\DataTypeScope;
use Illuminate\Database\Eloquent\Model;
use App\Traits\HasSnowflakePrimary;
use OwenIt\Auditing\Contracts\Auditable;

/**
 * @property \Illuminate\Database\Eloquent\Collection|\App\WarehouseEntryBoxItem[]|null $items
 * @package App
 */
class WarehouseEntryBox extends Model implements Auditable
{
    use HasSnowflakePrimary;

    use \OwenIt\Auditing\Auditable;

    protected $fillable = ['boxId'];

    protected $table = 'v2_warehouse_entry_boxes';

    public static function boot()
    {
        parent::boot();
        //只有调用类为当前类则注册DataTypeObserver。防止子类继承也直接注册上
        if (get_called_class() == __CLASS__) {
            self::observe(CreateDataTypeObserver::class);
        }
    }

    protected static function booted()
    {
        //只有调用类为当前类则注册DataTypeObserver。防止子类继承也直接注册上
        if (get_called_class() == __CLASS__) {
            static::addGlobalScope(new DataTypeScope());
        }
    }

    public function items()
    {
        return $this->hasMany(WarehouseEntryBoxItem::class, 'box_id');
    }

    public function entry()
    {
        return $this->belongsTo(WarehouseEntry::class, 'entry_id');
    }
}
