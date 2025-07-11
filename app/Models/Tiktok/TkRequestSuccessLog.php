<?php

namespace App\Models\Tiktok;

use App\Traits\HasSnowflakePrimary;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use OwenIt\Auditing\Auditable as AuditableTrait;
use OwenIt\Auditing\Contracts\Auditable;

/**
 * @property int                $id
 * @property int                $user_id
 * @property string             $request_type
 * @property array              $shop_info
 * @property array              $request
 * @property array              $response
 * @property string             $method
 * @property array              $append
 * @property string             $request_id
 * @property string             $host
 * @property string             $origin_host
 */
class TkRequestSuccessLog extends Model implements Auditable
{
    use AuditableTrait;
    use SoftDeletes;
    use HasSnowflakePrimary;

    protected $fillable = [
        'user_id',                            // 用户 ID
        'request_type',                       // 请求类型
        'shop_info',                          // 店铺信息
        'request',                            // 请求数据
        'response',                           // 响应数据
        'method',                             // 请求方法
        'append',                             // 附加信息
        'request_id',                         // 请求 ID
        'host',                               // 请求主机
        'origin_host',                        // 请求来源主机
    ];

    protected $casts = [
        'shop_info' => 'array',
        'request'   => 'array',
        'response'  => 'array',
        'append'    => 'array',
    ];
}
