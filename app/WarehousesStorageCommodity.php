<?php

namespace App;

use App\Exceptions\InventoryException;
use App\Exceptions\LogicException;
use App\Observers\UserDisableObserver;
use App\Services\BusinessEvents\BusinessEventsInventory;
use App\Services\Charge\Manager\CommodityStorageManager;
use App\Services\UserPanel\UserPanelService;
use App\Traits\CurrencyStorage;
use App\Traits\HasSnowflakePrimary;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use OwenIt\Auditing\Contracts\Auditable;

class WarehousesStorageCommodity extends Model implements Auditable
{
    use \OwenIt\Auditing\Auditable;
    use HasSnowflakePrimary;
    use SoftDeletes;

    use CurrencyStorage;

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

    public function container()
    {
        return $this->belongsTo(WarehousesStorage::class, 'container_id', 'container_id')->where([
            'warehouse_id' => $this->warehouse_id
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

    public function getStorageChargeDiscount($path)
    {
        return $this->user->getDiscount(
            $this->container->warehouse_id,
            UserPanelService::NAME_STORAGE,
            UserPanelService::TYPE_COMMODITY,
            UserPanelService::MODE_BY_CARGO,
            $path
        );
    }

    public static function boot()
    {
        parent::boot();
        self::currencyBoot();
        self::observe(UserDisableObserver::class);

        self::created(function (WarehousesStorageCommodity $model) {
            BusinessEventsInventory::availableIncreaseEvent($model->user_id, $model->warehouse_id, $model->commodity_id);
        });

        self::updated(function (WarehousesStorageCommodity $model) {
            if ($model->mounted_count > $model->getOriginal('mounted_count')) {
                Helper::writeLog('inventory', 'dispatch by WarehousesStorageCommodity update:' . $model->id . '|' . $model->commodity_id);
                BusinessEventsInventory::availableIncreaseEvent($model->user_id, $model->warehouse_id, $model->commodity_id);
            }
        });

        self::deleted(function (WarehousesStorageCommodity $model) {
        });
    }
}
