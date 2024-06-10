<?php

namespace App;

use App\Exceptions\LogicException;
use App\Models\WarehousesStorageCommoditiesBacklog;
use App\Services\Charge\Manager\BulkStorageBoxItemManager;
use App\Services\DataType\Observers\CreateDataTypeObserver;
use App\Services\DataType\Scopes\DataTypeScope;
use App\Services\UserPanel\UserPanelService;
use App\Traits\HasSnowflakePrimary;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Arr;
use OwenIt\Auditing\Contracts\Auditable;

class BulkStorageBoxItem extends Model implements Auditable
{
    use HasSnowflakePrimary;

    use \OwenIt\Auditing\Auditable;
    use SoftDeletes;

    protected $table = 'v2_warehouses_storage_box_commodities';

    private $chargeManager = null;

    protected $fillable = [
        'commodity_id',
        'count',
        'mounted_count',
        'tracking_id',
        'commodity_type',
        'put_on_at',
        'last_executed_at',
        'last_paid_at',
        'next_paid_at',
        'storage_batch_id',
        'container_id'
    ];

    public function box()
    {
        return $this->belongsTo(BulkStorageBox::class, 'box_id');
    }

    /**
     * commodity
     * @return BelongsTo
     */
    public function commodity()
    {
        return $this->belongsTo(BulkCommodity::class, 'commodity_id');
    }

    public function batch()
    {
        return $this->belongsTo(BulkWarehousesPutStorageBatch::class, 'storage_batch_id');
    }

    /**
     * @whj-notice 储位3.0之后，将能直接通过批次就能找到储位，所以这里不需要通过箱子找到储位
     * 另外，这个函数从返回一个 储位对象 改为 返回 关联(RelationShip)
     * 是为了和 小包批次 WarehousesStorageCommodity::container 函数保持一致， 以便于后续合并
     * 这样改动，可能会造成一些异常，应当在储位3.0改造中逐一修复
     */
    public function container()
    {
//                if (!$this->box || !$this->box->container) {
//                    return null;
//                }
//                return $this->box->container;
        return $this->belongsTo(BulkWarehouseStorage::class, 'container_id', 'container_id')->where([
            'warehouse_id' => $this->warehouse_id,
            'storage_area' => $this->storage_area
        ]);
    }

    public function currentContainer()
    {
        if (!$this->box || !$this->box->container) {
            return null;
        }
        return $this->box->container->currentHistory();
    }

    public function getContainerIdAttribute()
    {
        if (!$this->box) {
            return null;
        }

        return $this->box->container->container_id;
    }

    public function getUserIdAttribute()
    {
        return $this->commodity->user_id;
    }

    /**
     * 计算库龄（已经上架了多少天，向上取整， 满 24 小时算一天，不足一天算一天 ）
     * 如果不传时间，就按照当前时间来计算
     */
    public function putOnDays($current_time = null)
    {
        if ($this->put_on_at == null) {
            throw  new LogicException("没有上架时间");
        }
        if (!$current_time) {
            $current_time = Carbon::now();
        }
        $seconds = Carbon::parse($this->put_on_at)->diffInSeconds($current_time, true);
        return ceil($seconds / 86400);
    }

    /*
     * 根据当前库龄，及货物类型，到价格表中查找当天单价
    */
    public function getCurrentPrice(array $priceTable, $getDayRange = false)
    {
        $commodityType = $this->commodity->getCommodityType();

        $originPrice = 0;
        foreach ($priceTable["price_table"] as $record) {
            $dayRange = $record['days'];

            $mather = new RangeMatcher($dayRange);

            if ($mather->matching($this->putOnDays())) {
                try {
                    // 返回库龄区间，用于获取折扣
                    if ($getDayRange) {
                        return Helper::convertProductTypeRangeFormat($dayRange);
                    }
                    $lowerCommodityType = trim(strtolower($commodityType));
                    $originPrice = $record[$lowerCommodityType] ?? $record[$commodityType];
                    return $originPrice;
                } catch (\ErrorException $e) {
                    throw new \Exception('Cant find price of bulk commodity type ' . $commodityType);
                }
            }
        }

        if ($originPrice == 0) {
            throw new \Exception('Cant find price of bulk commodity type, ' . $commodityType);
        }
        return $originPrice;
    }


    public function getChargeManager()
    {
        if (!$this->chargeManager) {
            $this->chargeManager = new BulkStorageBoxItemManager($this);
        }
        return $this->chargeManager;
    }

    public function chargeDetails()
    {
        return $this->morphMany(ChargeDetail::class, 'chargeable');
    }

    public function getStorageChargeDiscount($path)
    {
        $discount =  $this->commodity->user->getDiscount(
            $this->box->container->warehouse_id,
            UserPanelService::NAME_STORAGE,
            UserPanelService::TYPE_BULK_COMMODITY,
            UserPanelService::MODE_BY_CARGO,
            $path
        );
        return $discount;
    }

    public function getStorageChargeDiscountByPath($discount, $path)
    {
        return $discount ? Arr::get($discount, $path, null) : null;
    }

    public function getStorageBusySeasonAddtionChargeDiscount()
    {
        return $this->commodity->user->getDiscount(
            $this->box->container->warehouse_id,
            UserPanelService::NAME_STORAGE_BUSY_SEASON_ADDTION,
            UserPanelService::TYPE_BULK_COMMODITY,
            UserPanelService::MODE_DEFAULT
        );
    }

    public static function chargeableItemsQuery(array $select = null)
    {
        $query = BulkStorageBoxItem::query()
            // ->where('next_paid_at', '<=', Carbon::now())
            ->where('mounted_count', '>', 0)
            ->whereHas('box.container.histories', function ($query) {
                $types = [BulkWarehouseStorage::SOURCE_RETURN_PLAN_ENTRY, BulkWarehouseStorage::TYPE_BOX, BulkWarehouseStorage::TYPE_TRUCK];
                return $query->whereRaw('released_at is null and source != ? and (type = ? or type = ?)', $types);
            });

        if ($select) {
            $query->select($select);
        }
        $query->setEagerLoads([]);
        return $query;
    }


    /**
     * @return \Illuminate\Database\Eloquent\Relations\HasMany
     * @whj-notice 若以后 大宗小包批次合并，则本函数可以删除
     */
    public function backlogsDraft()
    {
        return $this->hasMany(WarehousesStorageCommoditiesBacklog::class, 'batch_id')
            ->where('status', WarehousesStorageCommoditiesBacklog::STATUS_DRAFT);
    }

    /**
     * @whj-notice 若以后 大宗小包批次合并，则本函数可以删除
     */
    public function tryRelease()
    {
        if ($this->mounted_count > 0) {
            return;
        }

        $this->released_at = Carbon::now();
        $this->save();
    }

    /**
     * @param $userId
     * @param $warehouseId
     * @return array
     * 获取用户大宗仓租价格表
     */
    public static function getBulkPriceTable($userId, $warehouseId): array
    {
        $service = app('user_panel');
        $panelConfig = $service->getVendorConfig(
            $userId,
            $warehouseId,
            UserPanelService::NAME_VENDOR_SYS_STORAGE,
            UserPanelService::TYPE_BULK_COMMODITY,
            'price_table'
        ) ?: [];

        // 价格表配置文件
        $filePath = Helper::getCurrencyData([
            Warehouse::CURRENCY_USD => config_path() . '/storage/price_table/bulk_commodity.csv',
            Warehouse::CURRENCY_CAD => config_path() . '/storage/price_table/bulk_commodity_cad.csv',
        ], null, $warehouseId);
        $priceTableFilePath = $filePath;
        $priceTable = ["price_table" => Helper::readCsv($priceTableFilePath)];
        // 存在自定义价格表则覆盖
        if (!empty($panelConfig)) {
            $panelConfig = collect($panelConfig)->filter()->all();
            $priceTable = array_merge(
                $priceTable,
                ["price_table" => $panelConfig]
            );
        }
        return $priceTable;
    }

    public static function boot()
    {
        parent::boot();
        self::observe(CreateDataTypeObserver::class);
    }

    protected static function booted(): void
    {
        static::addGlobalScope(new DataTypeScope());
    }
}
