<?php

namespace App;

use App\Services\SingletonPool\PoolWarehouse;
use Illuminate\Database\Eloquent\Model;
use App\Traits\HasSnowflakePrimary;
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
 * @property string|null $country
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
 */
class Warehouse extends Model implements Auditable
{
    use \OwenIt\Auditing\Auditable;
    use HasSnowflakePrimary;

    public const DISABLE_WAREHOUSE_KEY = 'disabled_warehouses';

    public const TYPE_OFFICIAL = 'official';
    public const TYPE_JOINED = 'joined';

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
        'has_truck_service'
    ];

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
     * @return
     * 缓存禁用的仓库
     */
    public static function cacheDisabledWarehouse()
    {
        $disableWarehouseIds = self::where('active', false)->get()
            ->pluck('id', 'code')->toArray();
        Cache::set(self::DISABLE_WAREHOUSE_KEY, $disableWarehouseIds);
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
    }
}
