<?php
/**
 * Created by PhpStorm.
 * User: lihao
 * Date: 2018/5/5
 * Time: 下午4:08
 */

namespace App;

use Illuminate\Database\Eloquent\Model;
use OwenIt\Auditing\Contracts\Auditable;

/**
 * App\StatisticalData
 *
 * @property int $id
 * @property string $barcode
 * @property string $sku
 * @property int $user_id
 * @property int $week
 * @property int $twoweek
 * @property int $month
 * @property int $year
 * @property int $weekTotal
 * @property int $lastWeekTotal
 * @property int $week_status
 * @property int $week_change
 * @property float $week_ratio
 * @property int $monthTotal
 * @property int $premonthTotal
 * @property int $month_status
 * @property int $month_change
 * @property float $month_ratio
 * @property int $status
 * @property string $ctime
 * @property float $age
 * @property int $storage_count
 * @property string $type
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property-read \Illuminate\Database\Eloquent\Collection|\OwenIt\Auditing\Models\Audit[] $audits
 * @property-read int|null $audits_count
 * @method static \Illuminate\Database\Eloquent\Builder|\App\StatisticalData newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|\App\StatisticalData newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|\App\StatisticalData query()
 * @method static \Illuminate\Database\Eloquent\Builder|\App\StatisticalData whereAge($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\StatisticalData whereBarcode($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\StatisticalData whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\StatisticalData whereCtime($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\StatisticalData whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\StatisticalData whereLastWeekTotal($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\StatisticalData whereMonth($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\StatisticalData whereMonthChange($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\StatisticalData whereMonthRatio($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\StatisticalData whereMonthStatus($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\StatisticalData whereMonthTotal($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\StatisticalData wherePremonthTotal($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\StatisticalData whereSku($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\StatisticalData whereStatus($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\StatisticalData whereStorageCount($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\StatisticalData whereTwoweek($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\StatisticalData whereType($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\StatisticalData whereUpdatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\StatisticalData whereUserId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\StatisticalData whereWeek($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\StatisticalData whereWeekChange($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\StatisticalData whereWeekRatio($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\StatisticalData whereWeekStatus($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\StatisticalData whereWeekTotal($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\StatisticalData whereYear($value)
 * @mixin \Eloquent
 */
class StatisticalData extends Model implements Auditable
{
    use \OwenIt\Auditing\Auditable;

    protected $table = 'statistical_data';

    protected $fillable = [
        'barcode',
        'sku',
        'user_id',
        'week',
        'twoweek',
        'month',
        'year',
        'weekTotal',
        'lastWeekTotal',
        'week_status',
        'week_change',
        'week_ratio',
        'monthTotal',
        'premonthTotal',
        'month_status',
        'month_change',
        'month_ratio',
        'status',
        'ctime',
        'age',
        'storage_count',
        'type',
    ];
}
