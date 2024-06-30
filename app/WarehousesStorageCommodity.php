<?php

namespace App;

use App\Exceptions\InventoryException;
use App\Exceptions\LogicException;
use App\Models\WarehousesStorageCommoditiesBacklog;
use App\Observers\UserDisableObserver;
use App\Services\BusinessEvents\BusinessEventsInventory;
use App\Services\Charge\Manager\CommodityStorageManager;
use App\Services\DataType\Observers\CreateDataTypeObserver;
use App\Services\DataType\Scopes\DataTypeScope;
use App\Services\Notify\Feishu;
use App\Services\UserPanel\UserPanelService;
use App\Traits\CurrencyStorage;
use App\Traits\HasSnowflakePrimary;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use OwenIt\Auditing\Contracts\Auditable;

/**
 * @property WarehousesStorage $container
 * @property string $put_on_at
 * @property Commodity $commodity
 * @property StorageBox|null $box
 */
class WarehousesStorageCommodity extends Model implements Auditable
{
    use \OwenIt\Auditing\Auditable;
    use HasSnowflakePrimary;
    use SoftDeletes;

    use CurrencyStorage;

    protected $table = 'v2_warehouses_storage_box_commodities';

    protected $fillable = [
        'container_id',
        'count',
        'put_on_at',
        'warehouse_id',
        'released_at',
        'last_paid_at',
        'next_paid_at',
        'last_executed_at',
        'source',
        'mounted_count',
        'commodity_id',
        'user_id',
        'currency',
        'storage_area',
        'box_id',
        'storage_batch_id',
    ];

    public const FREE_DAYS = 31;
    private $chargeManager = null;

    public static function getFilters()
    {
        return [
            AppModel::warehouseFilter(),
            [
                'type' => 'text',
                'label' => 'user_id',
                'name' => 'userId',
            ],
            [
                'type' => 'tag',
                'label' => 'models.outbound-order.filter.SKU',
                'name' => 'barCode',
                'validations' => [
                    'isAlphanumericDash' => true
                ]
            ],
            [
                'type' => 'text',
                'label' => '储位',
                'name' => 'containerId',
                'validations' => [
                    'isAlphanumeric' => true
                ]
            ],
            [
                'type' => 'select',
                'label' => '状态',
                'name' => 'isEnabled',
                'options' => 'enums.commodity-enable'
            ]
        ];
    }

    /**
     * @var int 批次变动时，触发 AvaiInventoryIncreaseJob 的延迟时间，默认 60秒
     */
    private $avaiInventoryIncreaseJobDelay = 60;

    public function setAvaiInventoryIncreaseJobDelay(int $avaiInventoryIncreaseJobDelay): void
    {
        $this->avaiInventoryIncreaseJobDelay = $avaiInventoryIncreaseJobDelay;
    }

    public function container()
    {
        return $this->belongsTo(WarehousesStorage::class, 'container_id', 'container_id')->where([
            'warehouse_id' => $this->warehouse_id,
            'storage_area' => $this->storage_area
        ]);
    }

    public function commodity()
    {
        return $this->belongsTo(Commodity::class, 'commodity_id');
    }

    public function user()
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function tryRelease()
    {
        if ($this->mounted_count > 0) {
            return;
        }

        $this->released_at = Carbon::now();
        $this->save();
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
    public function getCurrentPrice($getDayRange = false)
    {
        //获取货物类型
        $commodityType = $this->commodity->getCommodityType();

        $service = app('user_panel');
        $panelConfig = $service->getVendorConfig(
            $this->user_id,
            $this->warehouse_id,
            UserPanelService::NAME_VENDOR_SYS_STORAGE,
            UserPanelService::TYPE_COMMODITY,
            'price_table'
        ) ?: [];

        //价格表配置文件
        $filePath = Helper::getCurrencyData([
            Warehouse::CURRENCY_USD => config_path() . '/storage/price_table/commodity.csv',
            Warehouse::CURRENCY_CAD => config_path() . '/storage/price_table/commodity_cad.csv'
        ], $this->currency);
        $priceTableFilePath = $filePath;
        $priceTable = ["price_table" => Helper::readCsv($priceTableFilePath)];
        // 存在自定义价格表则覆盖
        if (!empty($panelConfig)) {
            $panelConfig = collect($panelConfig)->filter()->all();
            $priceTable = array_merge(
                ["price_table" => Helper::readCsv($priceTableFilePath)],
                ["price_table" => $panelConfig]
            );
        }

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
                    throw new LogicException('Cant find price of commodity type ' . $commodityType);
                }
            }
        }

        if ($originPrice == 0) {
            throw new \Exception('Cant find price of bulk commodity type, ' . $commodityType);
        }
        return $originPrice;
    }

    public function chargeDetails()
    {
        return $this->morphMany(ChargeDetail::class, 'chargeable');
    }

    // IChargeable implements
    public function getChargeManager()
    {
        if (!$this->chargeManager) {
            $this->chargeManager = new CommodityStorageManager($this);
        }
        return $this->chargeManager;
    }

    public function getStorageBusySeasonAddtionChargeDiscount()
    {
        return $this->user->getDiscount(
            $this->container->warehouse_id,
            UserPanelService::NAME_STORAGE_BUSY_SEASON_ADDTION,
            UserPanelService::TYPE_COMMODITY,
            UserPanelService::MODE_DEFAULT
        );
    }

    public function getStorageChargeDiscount($commodityType, $putOnDays)
    {
        $discountRange = $this->user->getDiscount(
            $this->container->warehouse_id,
            UserPanelService::NAME_STORAGE,
            UserPanelService::TYPE_COMMODITY,
            UserPanelService::MODE_BY_CARGO,
            $commodityType
        );
        if ($discountRange) {
            foreach ($discountRange as $dayRange => $value) {
                $mather = new RangeMatcher($dayRange);
                if ($mather->matching($putOnDays)) {
                    return $value;
                }
            }
        }
        return null;
    }

    // 给定储位id, 先找到最早上架的批次所在的储位，找到该储位的所有批次，再找次早上架的所有批次，获得其所有批次，按照这个顺序
    public static function getByContainerIdsOrderByContainerAndPutOnAt($containerIds, $warehouseId)
    {
        // 拿到所有批次
        $batches = WarehousesStorageCommodity::whereIn('container_id', $containerIds)
            ->where('warehouse_id', $warehouseId)
            ->where('mounted_count', '>', 0)
            ->orderBy('put_on_at', 'asc')
            ->get();
        $storageCommodities = [];
        // 循环所有批次，按照储位顺序的最早上架顺序排序，放到 $storageCommodities 中
        while (count($batches) > 0) {
            $currentContainerId = $batches->first()->container_id;
            foreach ($batches as $key => $batch) {
                if ($batch['container_id'] == $currentContainerId) {
                    $storageCommodities[] = $batch;
                    unset($batches[$key]);
                }
            }
        }
        return $storageCommodities;
    }


    public function backlogsDraft()
    {
        return $this->hasMany(WarehousesStorageCommoditiesBacklog::class, 'batch_id')
            ->where('status', WarehousesStorageCommoditiesBacklog::STATUS_DRAFT);
    }

    public function box()
    {
        return $this->belongsTo(StorageBox::class, 'box_id');
    }

    public static function chargeableItemsQuery(array $select = null)
    {
        $query = WarehousesStorageCommodity::query()
            ->where('mounted_count', '>', 0)
            ->whereHas('box.container.histories', function ($query) {
                // 这里有一个 BulkWarehouseStorage的调用，等到三阶段的时候，会将 来源从 InventoryLog 移出来
                // 到时候在修改下这里的大宗调用
                $types = [BulkWarehouseStorage::SOURCE_RETURN_PLAN_ENTRY, WarehousesStorage::TYPE_BOX, WarehousesStorage::TYPE_TRUCK];
                return $query->whereRaw('released_at is null and source != ? and (type = ? or type = ?)', $types);
            });

        if ($select) {
            $query->select($select);
        }
        $query->setEagerLoads([]);
        return $query;
    }

    public static function boot()
    {
        parent::boot();
        self::currencyBoot();
        self::observe(CreateDataTypeObserver::class);
        self::observe(UserDisableObserver::class);

        self::created(function (WarehousesStorageCommodity $model) {
            BusinessEventsInventory::availableIncreaseEvent(
                $model->user_id,
                $model->warehouse_id,
                $model->commodity_id,
                OutboundOrder::class,
                $model->avaiInventoryIncreaseJobDelay
            );
        });

        self::updated(function (WarehousesStorageCommodity $model) {
            if ($model->mounted_count > $model->getOriginal('mounted_count')) {
                Helper::writeLog('inventory', 'dispatch by WarehousesStorageCommodity update:' . $model->id . '|' . $model->commodity_id);
                BusinessEventsInventory::availableIncreaseEvent(
                    $model->user_id,
                    $model->warehouse_id,
                    $model->commodity_id,
                    OutboundOrder::class,
                    $model->avaiInventoryIncreaseJobDelay
                );
            }
        });

        self::deleted(function (WarehousesStorageCommodity $model) {
        });

        self::saved(function (WarehousesStorageCommodity $batch) {
            $container = $batch->container;
            if ($container->maxcount < $container->getTotalMountedCountAttribute()) {
                $message = "储位：{$container->id},container_id: {$container->container_id} 库存大于最大容量,
                库存:{$container->getTotalMountedCountAttribute()}, 最大容量: {$container->maxcount}
                已阻止入库";
                Helper::writeLog('container', $message);
                Feishu::sendNotifyText($message, Feishu::LEVEL_WARN, [Feishu::TAG_STORAGE]);
                throw new InventoryException("储位：{$container->container_id} 当前容量已超最大容量 ");
            }

            if ($container->total_mounted_count >= $container->maxcount) {
                $container->is_full = true;
            } else {
                $container->is_full = false;
            }
            $container->save();
        });
    }

    protected static function booted(): void
    {
        static::addGlobalScope(new DataTypeScope());
    }
}
