<?php

namespace App;

use App\Exceptions\LogicException;
use App\Observers\UserDisableObserver;
use App\Services\Business\Charge\Manager\BulkTransportStorageHistoryManager;
use App\Services\Business\Charge\Manager\ReturnBulkStorageHistoryManager;
use App\Services\Internal\UserPanel\UserPanelService;
use App\Traits\CurrencyStorage;
use App\Traits\HasSnowflakePrimary;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use OwenIt\Auditing\Contracts\Auditable;
use App\Helper;

/**
 * App\WarehouseStorageHistory
 *
 * @property int $id
 * @property int $container_id
 * @property int $user_id
 * @property string $type
 * @property string $source
 * @property string $currency
 * @property User $user
 * @property WarehouseStorage $container
 * @property \Illuminate\Support\Carbon $held_at
 * @property \Illuminate\Support\Carbon|null $released_at 释放时间
 * @property string|null $last_paid_at 上次付款时间
 * @property string|null $next_paid_at 下次付款时间
 * @property string|null $last_executed_at 上次执行时间
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property \Illuminate\Support\Carbon|null $deleted_at
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\Audit[] $audits
 * @property-read int|null $audits_count
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\ChargeDetail[] $chargeDetails
 * @property-read int|null $charge_details_count
 */
class WarehouseStorageHistory extends Model implements Auditable
{
    use HasSnowflakePrimary;
    use SoftDeletes;
    use \OwenIt\Auditing\Auditable;
    use CurrencyStorage;

    public const FREE_DAYS = 31;

    protected $chargeManager = null;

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

    //protected $table = 'v2_storage_histories';

    public function container()
    {
        return $this->belongsTo(WarehouseStorage::class, 'container_id');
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
        return $this->type == WarehouseStorage::TYPE_TRANSPORT_BOX || $this->type == WarehouseStorage::TYPE_TRANSPORT_TRUCK;
    }

    public function isFromCommodity()
    {
        return $this->source == WarehouseStorage::SOURCE_FROM_COMMODITY;
    }

    public function isFromReturn()
    {
        return $this->source == WarehouseStorage::SOURCE_RETURN_PLAN_ENTRY;
    }

    public function isFromEntry()
    {
        return $this->source == WarehouseStorage::SOURCE_WAREHOUSE_ENTRY;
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
            UserPanelService::getDiscountTypeMap($this),
            UserPanelService::NAME_STORAGE_BUSY_SEASON_ADDTION,
            UserPanelService::TYPE_COMMON_COMMODITY,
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
            throw new LogicException(Helper::trans('warehouse-storage-history.put-on-days.no-held-time'));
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
        // 价格表配置文件
        $filePath = Helper::getCurrencyData([
            Warehouse::CURRENCY_USD => config_path() . '/storage/price_table/bulk_storage_transport_histories.csv',
            Warehouse::CURRENCY_CAD => config_path() . '/storage/price_table/bulk_storage_transport_histories_cad.csv'
        ], $this->currency);
        $priceTableFilePath = $filePath;
//        $priceTableFilePath = config_path() . '/storage/price_table/bulk_storage_transport_histories.csv';
        $priceTable = ["price_table" => Helper::readCsv($priceTableFilePath)];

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
            UserPanelService::getDiscountTypeMap($this),
            $name,
            UserPanelService::TYPE_COMMON_COMMODITY,
            $mode,
            $path,
        );
        if ($discountRange != null) {
            // 有折扣,且折扣值可能是 0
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
        self::observe(UserDisableObserver::class);
    }
}
