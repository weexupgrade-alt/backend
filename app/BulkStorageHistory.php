<?php

namespace App;

use App\Exceptions\LogicException;
use App\Observers\UserDisableObserver;
use App\Services\DataType\Observers\CreateDataTypeObserver;
use App\Services\DataType\Scopes\DataTypeScope;
use App\Services\UserPanel\UserPanelService;
use App\Traits\CurrencyStorage;
use App\Traits\HasSnowflakePrimary;
use Illuminate\Database\Eloquent\Model;
use OwenIt\Auditing\Contracts\Auditable;
use App\Services\Charge\Manager\BulkStorageHistoryManager;
use App\Services\Charge\IChargeable;
use App\Services\Charge\Manager\BulkTransportStorageHistoryManager;
use App\Services\Charge\Manager\ReturnBulkStorageHistoryManager;
use Carbon\Carbon;

/**
 * App\BulkStorageHistory
 * @property int $id
 * @property int $container_id
 * @property int $user_id
 * @property string $type
 * @property string $source
 * @property string $currency
 */
class BulkStorageHistory extends Model implements Auditable
{
    use HasSnowflakePrimary;

    use \OwenIt\Auditing\Auditable;
    use CurrencyStorage;

    public const FREE_DAYS = 31;

    private $chargeManager = null;

    protected $dates = ['held_at', 'released_at'];

    protected $fillable = [
        'container_id',
        'user_id',
        'type',
        'source',
        'held_at',
        'released_at',
        'last_executed_at',
        'last_paid_at',
        'next_paid_at',
        'currency',
    ];

    protected $table = 'v2_storage_histories';

    public function container()
    {
        return $this->belongsTo(BulkWarehouseStorage::class, 'container_id');
    }

    public function user()
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function chargeDetails()
    {
        return $this->morphMany(ChargeDetail::class, 'chargeable');
    }

    public function isFree()
    {
        return Carbon::now()->diffInDays($this->held_at) <= static::FREE_DAYS;
    }

    public function isTransport()
    {
        return $this->type == BulkWarehouseStorage::TYPE_TRANSPORT_BOX || $this->type == BulkWarehouseStorage::TYPE_TRANSPORT_TRUCK;
    }

    public function isFromCommodity()
    {
        return $this->source == BulkWarehouseStorage::SOURCE_FROM_COMMODITY;
    }

    public function isFromReturn()
    {
        return $this->source == BulkWarehouseStorage::SOURCE_RETURN_PLAN_ENTRY;
    }

    public function isFromEntry()
    {
        return $this->source == BulkWarehouseStorage::SOURCE_WAREHOUSE_ENTRY;
    }

    // IChargeable implements
    public function getChargeManager()
    {
        if ($this->chargeManager) {
            return $this->chargeManager;
        }

        if ($this->isFromReturn()) {
            $this->chargeManager = new ReturnBulkStorageHistoryManager($this);
        } elseif ($this->isTransport()) {
            $this->chargeManager = new BulkTransportStorageHistoryManager($this);
        }

        return $this->chargeManager;
    }

    // IChargeable implements
    public function getOrderId()
    {
        return null;
    }

    public function getStorageBusySeasonAddtionChargeDiscount()
    {
        return $this->user->getDiscount(
            $this->container->warehouse_id,
            UserPanelService::NAME_STORAGE_BUSY_SEASON_ADDTION,
            UserPanelService::TYPE_BULK_COMMODITY,
            UserPanelService::MODE_DEFAULT
        );
    }

    /**
     * 计算库龄（已经上架了多少天，向上取整， 满 24 小时算一天，不足一天算一天 ）
     * 如果不传时间，就按照当前时间来计算
     * @param $current_time
     * @return float
     * @throws LogicException
     */
    public function putOnDays($current_time = null)
    {
        if ($this->held_at == null) {
            throw  new LogicException("没有入库时间");
        }
        if (!$current_time) {
            $current_time = Carbon::now();
        }
        $seconds = Carbon::parse($this->held_at)->diffInSeconds($current_time, true);
        return ceil($seconds / 86400);
    }

    /**
     * 根据当前库龄，及货物类型，到价格表中查找当天单价
     * @param $getDayRange
     * @return int|mixed|string|null
     * @throws LogicException
     */
    public function getCurrentPrice($getDayRange = false)
    {
        $service = app('user_panel');
        $panelConfig = $service->getVendorConfig(
            $this->user_id,
            $this->container->warehouse_id,
            UserPanelService::NAME_VENDOR_SYS_STORAGE,
            UserPanelService::TYPE_BULK_COMMODITY,
            'price_table'
        ) ?: [];

        // 价格表配置文件
        $filePath = Helper::getCurrencyData([
            Warehouse::CURRENCY_USD => config_path() . '/storage/price_table/bulk_storage_transport_histories.csv',
            Warehouse::CURRENCY_CAD => config_path() . '/storage/price_table/bulk_storage_transport_histories_cad.csv'
        ], $this->currency);
        $priceTableFilePath = $filePath;
//        $priceTableFilePath = config_path() . '/storage/price_table/bulk_storage_transport_histories.csv';
        $priceTable = ["price_table" => Helper::readCsv($priceTableFilePath)];
        // 存在自定义价格表则覆盖
        if (!empty($panelConfig)) {
            $panelConfig = collect($panelConfig)->filter()->all();
            $priceTable = array_merge(
                $priceTable,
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
                    return $record['default'];
                } catch (\ErrorException $e) {
                    throw new \Exception('Cant find price of bulk storage history id ' . $this->id);
                }
            }
        }

        if ($originPrice == 0) {
            throw new \Exception('Cant find price of bulk storage history id ' . $this->id);
        }
        return $originPrice;
    }

    public function getStorageChargeDiscount($commodityType = null, $putOnDays = null)
    {
        $name = $this->isTransport() ? UserPanelService::NAME_TRANSPORT_STORAGE : UserPanelService::NAME_STORAGE;
        $mode = $this->isTransport() ? UserPanelService::MODE_DEFAULT : UserPanelService::MODE_BY_CARGO;
        $path = $this->isTransport() ? null : $commodityType;

        $discountRange = $this->user->getDiscount(
            $this->container->warehouse_id,
            $name,
            UserPanelService::TYPE_BULK_COMMODITY,
            $mode,
            $path,
        );
        if ($discountRange) {
            // 有折扣
            if ($path && $putOnDays) {
                // 非转运货物折扣,根据库龄获取
                foreach ($discountRange as $dayRange => $value) {
                    $mather = new RangeMatcher($dayRange);
                    if ($mather->matching($putOnDays)) {
                        return $value;
                    }
                }
            }
            return $discountRange;
        }
        return null;
    }

    public static function boot()
    {
        parent::boot();
        self::currencyBoot();
        self::observe(CreateDataTypeObserver::class);
        self::observe(UserDisableObserver::class);
    }

    protected static function booted()
    {
        static::addGlobalScope(new DataTypeScope());
    }
}
