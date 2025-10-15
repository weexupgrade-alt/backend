<?php

namespace App\Models\SfExpress;

use App\Traits\HasSnowflakePrimary;
use App\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;
use OwenIt\Auditing\Auditable as AuditableTrait;
use OwenIt\Auditing\Contracts\Auditable;

/**
 * Class SfInboundOrdersCancel
 *
 * @package App\Models\SfExpress
 * @property int         $id
 * @property int         $user_id                   所属至美通用户ID
 * @property string      $sf_inbound_order_id       关联的 sf_inbound_orders 表的 id 字段
 * @property int|null    $sf_user_id                关联 sf_users 表的 id 字段
 * @property string      $transaction_id            事务ID，去重用
 * @property string      $company_code              货主编码
 * @property string      $warehouse_code            仓库编码
 * @property string      $order_code                入库单号
 * @property string      $erp_order                 订单号
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property Carbon|null $deleted_at
 */
class SfInboundOrdersCancel extends Model implements Auditable
{
    use AuditableTrait;
    use SoftDeletes;
    use HasSnowflakePrimary;

    protected $table = 'sf_inbound_orders_cancel';
    protected $fillable = [
        'user_id',
        'sf_user_id',
        'sf_inbound_order_id',
        'transaction_id',
        'company_code',
        'warehouse_code',
        'order_code',
        'erp_order',
    ];

    /**
     * 关联用户
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id', 'id');
    }
}
