<?php

namespace App;

use App\Exceptions\InventoryException;
use App\Exceptions\LogicException;
use App\Models\WarehouseStorageCommodityBacklog;
use App\Observers\UserDisableObserver;
use App\Services\BusinessEvents\BusinessEventsInventory;
use App\Services\Charge\Manager\CommodityStorageManager;
use App\Services\Charge\Manager\ReturnBulkStorageHistoryManager;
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
 * @property WarehouseStorage $container
 * @property string $put_on_at
 * @property Commodity $commodity
 * @property WarehouseStorageBox|null $box
 */
class WarehouseStorageBoxCommodity extends BoxItem implements Auditable
{
    use \OwenIt\Auditing\Auditable;
    use HasSnowflakePrimary;
    use SoftDeletes;

    use CurrencyStorage;

    //protected $table = 'warehouses_storage_box_commodities';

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

        //原大宗字段
        'tracking_id',
        'commodity_type',
    ];

    public const FREE_DAYS = 31;
    protected $chargeManager = null;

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


    public function commodity()
    {
        return $this->belongsTo(Commodity::class, 'commodity_id')->withTrashed();
    }

    public function batch()
    {
        return $this->belongsTo(PutawayWarehouseStorageBatch::class, 'storage_batch_id');
    }

    public function currentContainer()
    {
        if (!$this->box || !$this->box->container) { /** @phpstan-ignore-line */
            return null;
        }
        return $this->box->container->currentHistory();
    }

    public function getUserIdAttribute()
    {
        return $this->commodity->user_id;
    }

    public function user()
    {
        return $this->belongsTo(User::class, 'user_id');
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

    /**
     * @param $userId
     * @param $warehouseId
     * @return array
     * 获取用户仓租价格表
     */
    public static function getPriceTable($userId, $warehouseId): array
    {
        $service = app('user_panel');
        $panelConfig = $service->getVendorConfig(
            $userId,
            $warehouseId,
            UserPanelService::NAME_VENDOR_SYS_STORAGE,
            UserPanelService::TYPE_COMMON_COMMODITY,
            'price_table'
        ) ?: [];

        // 价格表配置文件
        $filePath = Helper::getCurrencyData([
            Warehouse::CURRENCY_USD => config_path() . '/storage/price_table/commodity.csv',
            Warehouse::CURRENCY_CAD => config_path() . '/storage/price_table/commodity_cad.csv'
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


    public function chargeDetails()
    {
        return $this->morphMany(ChargeDetail::class, 'chargeable');
    }

    // IChargeable implements
    public function getChargeManager()
    {
        if (!$this->chargeManager) {
            if ($this->source == BulkWarehouseStorage::SOURCE_RETURN_PLAN_ENTRY) {
                $this->chargeManager = new ReturnBulkStorageHistoryManager($this);
            } else {
                $this->chargeManager = new CommodityStorageManager($this);
            }
        }
        return $this->chargeManager;
    }

    public function getStorageBusySeasonAddtionChargeDiscount()
    {
        return $this->user->getDiscount(
            $this->container->warehouse_id,
            UserPanelService::getDiscountTypeMap($this),
            UserPanelService::NAME_STORAGE_BUSY_SEASON_ADDTION,
            UserPanelService::TYPE_COMMON_COMMODITY,
            UserPanelService::MODE_DEFAULT
        );
    }

    public function getStorageChargeDiscount($commodityType, $putOnDays)
    {
        $discountRange = $this->commodity->user->getDiscount(
            $this->box->container->warehouse_id,
            UserPanelService::getDiscountTypeMap($this),
            UserPanelService::NAME_STORAGE,
            UserPanelService::TYPE_COMMON_COMMODITY,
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


    public function getStorageChargeDiscountByPath($discountRange, $commodityType, $putOnDays)
    {
        if ($discountRange && isset($discountRange[$commodityType])) {
            foreach ($discountRange[$commodityType] as $dayRange => $value) {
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
        $batches = WarehouseStorageBoxCommodity::whereIn('container_id', $containerIds)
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

    public function box()
    {
        return $this->belongsTo(WarehouseStorageBox::class, 'box_id');
    }

    public static function chargeableItemsQuery(array $select = null)
    {
        $query = WarehouseStorageBoxCommodity::query()
            ->where('mounted_count', '>', 0)
            ->whereHas('batch', function ($query) {
                // 但是这里从批次来源来拿取数据的话，会拿取到转运的数据，所以在下面继续判断非转运
                return $query->where('source', '!=', BulkWarehouseStorage::SOURCE_RETURN_PLAN_ENTRY);
            })
            ->whereHas('box.container', function ($query) {
                // 由于拿的是所有的批次，会涉及到转运批次，所以此处去除转运部分的
                return $query->where('is_transport', false);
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

        self::saved(function ($batch) {
            $container = $batch->container;
            if (!empty($container)) {
                if (empty($container->is_transport)) {
                    // 转运储位不进行这个判断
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
                }
            }
        });
    }

    protected static function booted(): void
    {
        //static::addGlobalScope(new DataTypeScope());
    }
}
