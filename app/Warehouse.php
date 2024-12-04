<?php

namespace App;

use App\Exceptions\LogicException;
use App\Services\SingletonPool\PoolWarehouse;
use Illuminate\Database\Eloquent\Model;
use App\Traits\HasSnowflakePrimary;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Cache;
use OwenIt\Auditing\Contracts\Auditable;

/**
 * \App\Warehouse
 *
 * @property int $id
 * @property string|null $phone
 * @property string|null $postal_code
 * @property string|null $state
 * @property string|null $city
 * @property string|null $street1
 * @property string|null $street2
 * @property string|null $contact_name
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property string|null $country 仓库对应的国家
 * @property string|null $code
 * @property string $type
 * @property string $gmt_offset
 * @property bool $active
 * @property bool $has_truck_service 是否有卡车服务
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\Audit[] $audits
 * @property-read int|null $audits_count
 * @method static \Illuminate\Database\Eloquent\Builder|Warehouse newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|Warehouse newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|Warehouse query()
 * @method static \Illuminate\Database\Eloquent\Builder|Warehouse whereActive($value)
 * @method static \Illuminate\Database\Eloquent\Builder|Warehouse whereCity($value)
 * @method static \Illuminate\Database\Eloquent\Builder|Warehouse whereCode($value)
 * @method static \Illuminate\Database\Eloquent\Builder|Warehouse whereContactName($value)
 * @method static \Illuminate\Database\Eloquent\Builder|Warehouse whereCountry($value)
 * @method static \Illuminate\Database\Eloquent\Builder|Warehouse whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder|Warehouse whereGmtOffset($value)
 * @method static \Illuminate\Database\Eloquent\Builder|Warehouse whereHasTruckService($value)
 * @method static \Illuminate\Database\Eloquent\Builder|Warehouse whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|Warehouse wherePhone($value)
 * @method static \Illuminate\Database\Eloquent\Builder|Warehouse wherePostalCode($value)
 * @method static \Illuminate\Database\Eloquent\Builder|Warehouse whereState($value)
 * @method static \Illuminate\Database\Eloquent\Builder|Warehouse whereStreet1($value)
 * @method static \Illuminate\Database\Eloquent\Builder|Warehouse whereStreet2($value)
 * @method static \Illuminate\Database\Eloquent\Builder|Warehouse whereType($value)
 * @method static \Illuminate\Database\Eloquent\Builder|Warehouse whereUpdatedAt($value)
 * @mixin \Eloquent
 * @property string $currency  仓库对应货币参数
 */
class Warehouse extends Model implements Auditable
{
    use \OwenIt\Auditing\Auditable;
    use HasSnowflakePrimary;
    use SoftDeletes;

    public const DISABLE_WAREHOUSE_KEY = 'disabled_warehouses';

    public const TYPE_OFFICIAL = 'official';
    public const TYPE_JOINED = 'joined';

    /**
     * 仓库涉及到的两个币种
     */
    public const CURRENCY_USD = 'USD';
    public const CURRENCY_CAD = 'CAD';

    /**
     * 仓库对应的区域
     */
    public const AREA_RACK = 'rack'; // 流通区
    public const AREA_STACK = 'stack'; // 密集区

    /**
     * 储位细分的类型
     */
    public const CONTAINER_AREA_TYPE_DEFAULT = 'default'; // 默认类型，保持和 区域一致
    public const CONTAINER_AREA_TYPE_TRAY = 'tray'; // 默认类型，保持和 区域一致

    public const CACHE_GET_WAREHOUSE_CURRENCY_FOR_ID_KEY = 'cache_get_warehouse_currency_key_for_%s';

    protected $fillable = [
        'phone',
        'postal_code',
        'state',
        'city',
        'street1',
        'street2',
        'contact_name',
        'country',
        'code',
        'type',
        'gmt_offset',
        'active',
        'has_truck_service',
        'has_robot_service',
        'currency',
    ];

    /**
     * 返回区域列表，多用于参数验证
     */
    public static function getAreaList()
    {
        return [
            Warehouse::AREA_RACK,
            Warehouse::AREA_STACK,
        ];
    }

    /**
     * 获取区域名称
     * @return string[]
     */
    public static function getAreaName()
    {
        return [
            Warehouse::AREA_RACK => '流通区',
            Warehouse::AREA_STACK => '密集区',
        ];
    }

    /**
     *  返回多币种列表，多用于参数验证
     */
    public static function getCurrencyList()
    {
        return [
            Warehouse::CURRENCY_USD,
            Warehouse::CURRENCY_CAD
        ];
    }

    /**
     * 获取币种的名称
     * @return string[]
     */
    public static function getCurrencyName()
    {
        return [
            self::CURRENCY_USD => '美元',
            self::CURRENCY_CAD => '加拿大元',
        ];
    }

    /**
     * 返回默认的币种，由于仓库开始默认的时候是没有币种的，所以默认返回是 USD，
     * 如果已经存的有币种，那么就正常返回
     * @return string
     */
    public function getCurrencyAttribute($value)
    {
        if (empty($value)) {
            throw new LogicException('仓库还没有设置币种');
        }
        return $value;
    }

    public static function getCurrencyForWarehouseId($warehouseId)
    {
        // 从缓存里面拿 改为直接查询，注释暂时不删除，观察一段时间性能情况 2023.9.1
//        $cacheKey = sprintf(self::CACHE_GET_WAREHOUSE_CURRENCY_FOR_ID_KEY, $warehouseId);
//        $currency = Cache::get($cacheKey);
//
//        if (empty($currency)) {
        $warehouse = Warehouse::query()->findOrFail($warehouseId);
//        $currency = $warehouse->currency;
//            Cache::put($cacheKey, $currency, 5 * 60);
//        }
        return $warehouse->currency;
    }

    public static function singleton($id)
    {
        $sPool = PoolWarehouse::i();
        if (!$sPool->exists($id)) {
            $sPool->set($id, static::findOrFail($id));
        }
        return $sPool->get($id);
    }

    public static function isSupported($id)
    {
        if (!is_numeric($id)) {
            return false;
        }

        return self::find($id);
    }

    public static function byCode($code = 'IL1')
    {
        return self::where('code', $code)->first();
    }

    public static function columnList($column = 'id')
    {
        return self::all()
            ->pluck($column)
            ->toArray();
    }

    /**
     * 此函数弃用，后续删除
     */
    public function getUTCOffset($date)
    {
        // 夏令时UTC的日期范围
        $dateUTC = \Carbon\Carbon::parse($date)->setTimezone('UTC');
        $daylight = config('daylight_dates.' . $dateUTC->format('Y'));

        if (!$daylight) {
            return null;
        }

        // 冬令时的偏移量
        $offset = explode('-', $this->gmt_offset);
        $offset = -$offset[1];

        if ($dateUTC->between($daylight['from'], $daylight['to'])) {
            $offset = $offset + 1;
        }

        return $offset;
    }

    public function getAddress()
    {
        return $this->state . ' ' . $this->street1;
    }

    /**
     * 缓存禁用的仓库
     */
    public static function cacheDisabledWarehouse()
    {
        $disableWarehouseIds = self::where('active', false)->get()
            ->pluck('id', 'code')->toArray();
        Cache::put(self::DISABLE_WAREHOUSE_KEY, $disableWarehouseIds);
        return $disableWarehouseIds;
    }

    /**
     * @param $id
     * @return bool
     * 通过仓库id, 判断某仓库是否启用
     */
    public static function isDisable($id)
    {
        if (!Cache::has(self::DISABLE_WAREHOUSE_KEY)) {
            $disabledWarehouseIds = self::cacheDisabledWarehouse();
        } else {
            $disabledWarehouseIds = Cache::get(self::DISABLE_WAREHOUSE_KEY);
        }
        return in_array($id, $disabledWarehouseIds);
    }

    /**
     * @param $id
     * @return bool
     * 通过仓库code, 判断某仓库是否启用
     */
    public static function isDisableByCode($code)
    {
        if (!Cache::has(self::DISABLE_WAREHOUSE_KEY)) {
            $disabledWarehouseIds = self::cacheDisabledWarehouse();
        } else {
            $disabledWarehouseIds = Cache::get(self::DISABLE_WAREHOUSE_KEY);
        }
        return array_key_exists($code, $disabledWarehouseIds);
    }

    /**
     * 读取所有启用的仓库
     */
    public static function getActiveWarehouses($columes = [])
    {
        $query = Warehouse::where('active', true);
        if (count($columes) > 0) {
            $query = $query->select($columes);
        }
        return $query->orderBy('code', 'asc')->get();
    }

    public static function boot()
    {
        parent::boot();
        self::saved(function (Warehouse $warehouse) {
            Warehouse::cacheDisabledWarehouse();
        });
        self::updated(function (Warehouse $warehouse) {
            // 修改缓存数据
            Cache::put(
                sprintf(self::CACHE_GET_WAREHOUSE_CURRENCY_FOR_ID_KEY, $warehouse->id),
                $warehouse->currency,
                5 * 60
            );
        });
    }

    public function getTotalCount($item, $warehouseId)
    {
        if (get_class($item) == Commodity::class) {
            return $item->totalCountByWarehouse($warehouseId);
        } else {
            return $item->warehouseMountedCount($warehouseId);
        }
    }
}
