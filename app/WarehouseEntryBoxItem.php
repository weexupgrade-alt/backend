<?php

namespace App;

use App\Exceptions\LogicException;
use App\Services\CommodityMerge\Observers\CommodityMergeBuCreatedObserver;
use App\Services\DataType\Observers\CreateDataTypeObserver;
use App\Services\SingletonPool\PoolIsFirstEntry;
use App\Traits\HasSnowflakePrimary;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use OwenIt\Auditing\Contracts\Auditable;

class WarehouseEntryBoxItem extends Model implements Auditable
{
    use HasSnowflakePrimary;
    use \OwenIt\Auditing\Auditable;

    protected $fillable = ['commodity_id', 'is_imported_in_order', 'count'];
    protected $appends = [
        // 'declareEnglishName',
        // 'declareChineseName',
        // 'SKU',
        // 'declareValue',
        // 'weight',
        // 'barCode',
    ];

    //protected $table = 'v2_warehouse_entry_box_items';

    public static function boot()
    {
        parent::boot();
        //只有调用类为当前类则注册DataTypeObserver。防止子类继承也直接注册上
        //注意ReturnPlanEntryBoxItem也继承此类。而ReturnPlanEntryBoxItem是不需要注册DataTypeObserver的
        if (in_array(get_called_class(), [WarehouseEntryBoxItem::class, BulkWarehouseEntryBoxItem::class])) {
            self::observe(CreateDataTypeObserver::class);
        }
        // 进行创建时，查看准备创建的业务内是否存在准备合并的产品
        self::observe(CommodityMergeBuCreatedObserver::class);
    }

    protected static function booted()
    {
    }

    public function commodity()
    {
        return $this->belongsTo(Commodity::class)->withTrashed();
    }

    public function entry()
    {
        return $this->hasOneThrough(WarehouseEntry::class, WarehouseEntryBox::class, 'id', 'id', 'box_id', 'entry_id')->withTrashed();
    }

    public function box()
    {
        return $this->belongsTo(WarehouseEntryBox::class, 'box_id');
    }

    public function getBarCodeAttribute()
    {
        return $this->commodity ? $this->commodity->barCode : '';
    }

    public function getDeclareEnglishNameAttribute()
    {
        return $this->commodity ? $this->commodity->declareEnglishName : '';
    }

    public function getDeclareChineseNameAttribute()
    {
        return $this->commodity ? $this->commodity->declareChineseName : '';
    }

    public function getDeclareValueAttribute()
    {
        return $this->commodity ? $this->commodity->declareValue : '';
    }

    public function getWeightAttribute()
    {
        return $this->commodity ? $this->commodity->weight : '';
    }

    public function getSKUAttribute()
    {
        return $this->commodity ? $this->commodity->SKU : '';
    }

    public function getIsInOrderAttribute()
    {
        return !!$this->box->order_id;
    }

    public function getIsFirstEntryAttribute()
    {
        return $this->commodity->isFirstEntry($this->entry->warehouse_id);
    }

    /**
     * 若是超大头程有上千个箱子，但实际对应产品不多，通过单例池来提升性能
     * 这里通过产品 id 和仓库 id 设置对应的缓存，避免多次重复查询
     */
    public function getSingletonIsFirstEntry()
    {
        $sPool = PoolIsFirstEntry::i();
        $id = $this->commodity->id . $this->entry->warehouse_id;
        if (!$sPool->exists($id)) {
            $sPool->set($id, $this->isFirstEntry);
        }
        return $sPool->get($id);
    }

    public function mounted()
    {
        return $this->mounted_count > 0;
    }

    public function check($count, $unqualifiedCount = null)
    {
        if ($unqualifiedCount) {
            $this->unqualified_count += $unqualifiedCount;
        }

        $this->mounted_count += $count;
        $this->real_count += $count;

        if ($this->real_count > $this->count) {
            // throw new LogicException("实到数" . $this->real_count . "在此次上架后将超过计划上架数" . $this->count . ", 上架失败...");
        }
        // 非转运头程，因为不是按照箱子来清点的，会把实到数累加到某一个 box_itm 上，所以非转运头程无需校验
        if ($this->entry->is_transport && $this->mounted_count > $this->count) {
            throw new LogicException("实到数" . $this->mounted_count . "在此次上架后将超过计划上架数" . $this->count . ", 上架失败...");
        }

        //记录上架时间
        $this->put_on_at = Carbon::now();
        $this->save();

        $this->box->check();
    }
}
