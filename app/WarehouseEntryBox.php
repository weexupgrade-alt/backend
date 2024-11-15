<?php

namespace App;

use App\Exceptions\LogicException;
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

    public const STATE_WAIT = 'waiting_check'; // 初始状态：未上架、未清点
    public const STATE_STOCKTAKE = 'stock_take'; // 已清点
    public const STATE_CHECKED = 'checked'; // 已上架
    public const STATE_DISABLED = 'disabled';

    protected $fillable = ['boxId'];

    //protected $table = 'v2_warehouse_entry_boxes';

    public static function boot()
    {
        parent::boot();
        //只有调用类为当前类则注册DataTypeObserver。防止子类继承也直接注册上
        //注意ReturnPlanEntryBox也继承此类。而ReturnPlanEntryBox是不需要注册DataTypeObserver的
        if (in_array(get_called_class() ,[WarehouseEntryBox::class,BulkWarehouseEntryBox::class])) {
            self::observe(CreateDataTypeObserver::class);
        }

        self::updating(function (WarehouseEntryBox $model) {
            if ($model->getOriginal('state') === self::STATE_DISABLED) { //弃用的箱子一般不给update
                if (
                    !is_null($model->getOriginal('order_id'))
                    && is_null($model->order_id)
                    && $model->state === self::STATE_DISABLED
                ) {
                    //如果是把箱子去除发货订单绑定，并且保留弃用状态，那么就不阻止。
                } else {
                    throw new LogicException('The entry box is disabled. ID:' . $model->id);
                }
            }
        });
    }

    protected static function booted()
    {
    }

    public function items()
    {
        return $this->hasMany(WarehouseEntryBoxItem::class, 'box_id');
    }

    public function entry()
    {
        return $this->belongsTo(WarehouseEntry::class, 'entry_id');
    }

    public function order()
    {
        return $this->belongsTo(OutboundOrder::class, 'order_id');
    }

    public function check()
    {
        if (in_array($this->state, [static::STATE_WAIT, static::STATE_STOCKTAKE])) {
            $this->state = static::STATE_CHECKED;
            $this->save();
        }
    }


    public function holdOrder($id = null)
    {
        $this->order_id = $id;
        $this->save();
    }

    public function validateTransport($boxItems, $shouldChecked = false)
    {
        foreach ($boxItems as $item) {
            $query = WarehouseEntryBoxItem::query();

            if ($shouldChecked) {
                $query = $query->whereHas('box', function ($q) {
                    $q->where('state', static::STATE_CHECKED);
                });
            }

            $item = $query->where('box_id', $this->id)
                ->where('commodity_id', $item['commodity_id'])
                ->where('mounted_count', $item['count'])
                ->first();
            if (!$item) {
                return false;
            }
        }

        return true;
    }

    public function disable()
    {
        if ($this->state !== self::STATE_CHECKED) {
            throw new LogicException('Only checked box can be disabled. ID=' . $this->id);
        }
        $this->state = self::STATE_DISABLED;
        $this->save();
    }
}
