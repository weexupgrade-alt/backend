<?php

namespace App;

use App\Exceptions\LogicException;
use App\Services\Global\SingletonPool\PoolIsFirstEntry;
use App\Traits\HasSnowflakePrimary;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use OwenIt\Auditing\Contracts\Auditable;

/**
 * App\InboundOrderBoxItem
 *
 * @property Commodity $commodity
 * @property int $commodity_id
 * @property InboundOrderBox $box
 * @property InboundOrder $entry
 * @property int $id
 * @property int $box_id
 * @property string|null $state
 * @property int $count
 * @property int $mounted_count
 * @property int $real_count
 * @property int $unqualified_count
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property string|null $put_on_at 上架时间
 * @property \Illuminate\Support\Carbon|null $deleted_at
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\Audit[] $audits
 * @property-read int|null $audits_count
 * @property-read mixed $bar_code
 * @property-read mixed $declare_chinese_name
 * @property-read mixed $declare_english_name
 * @property-read mixed $declare_value
 * @property-read mixed $is_first_entry
 * @property-read mixed $is_in_order
 * @property-read mixed $s_k_u
 * @property-read mixed $weight
 */
class InboundOrderBoxItem extends Model implements Auditable
{
    use HasSnowflakePrimary;
    use \OwenIt\Auditing\Auditable;
    use SoftDeletes;

    protected $fillable = ['commodity_id', 'is_imported_in_order', 'count', 'box_id', 'id'];
    protected $appends = [];

    //protected $table = 'v2_warehouse_entry_box_items';

    // 数据批量插入之前，模型调用此函数来手动调用对应laravel 事件
    public function batchInsertBeforeEvent(): void
    {
        event('eloquent.saving: ' . get_class($this), $this);
        event('eloquent.creating: ' . get_class($this), $this);
    }

    // 数据批量插入之后，模型调用此函数来手动调用对应laravel 事件
    public function batchInsertAfterEvent(): void
    {
        event('eloquent.created: ' . get_class($this), $this);
        event('eloquent.saved: ' . get_class($this), $this);
    }

    public static function boot()
    {
        parent::boot();
    }

    public function generateTags(): array
    {
        //记录当前请求的批次uuid到tags里，方便关联分析串联审计日志
        // ASN编码, 请求批次uuid,操作人名称，操作人角色名
        return [
            /** @phpstan-ignore-next-line */
            $this->entry?->entryId,
            implode(',', Helper::getCurrentRequestUUidAndUserAndRoleName()),
        ];
    }

    public function commodity()
    {
        return $this->belongsTo(Commodity::class)->withTrashed();
    }

    /**
     * @return \Illuminate\Database\Eloquent\Relations\HasOneThrough
     */
    public function entry()
    {
        return $this->hasOneThrough(InboundOrder::class, InboundOrderBox::class, 'id', 'id', 'box_id', 'entry_id')->withTrashed();
    }

    /**
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo
     */
    public function box()
    {
        return $this->belongsTo(InboundOrderBox::class, 'box_id');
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
            // throw new LogicException(Helper::trans('inbound-order-box-item.check.real-count-exceed', ['real_count' => $this->real_count, 'count' => $this->count]));
        }
        // 非转运头程，因为不是按照箱子来清点的，会把实到数累加到某一个 box_itm 上，所以非转运头程无需校验
        if ($this->entry->is_transport && $this->mounted_count > $this->count) {
            throw new LogicException(Helper::trans('inbound-order-box-item.check.mounted-count-exceed', ['mounted_count' => $this->mounted_count, 'count' => $this->count]));
        }

        //记录上架时间
        $this->put_on_at = Carbon::now();
        $this->save();

        $this->box->check();
    }
}
