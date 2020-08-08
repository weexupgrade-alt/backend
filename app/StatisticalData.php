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

class StatisticalData extends Model implements Auditable
{
    use \Spiritix\LadaCache\Database\LadaCacheTrait;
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
