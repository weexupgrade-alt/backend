<?php

namespace App\Models;

use App\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;
use OwenIt\Auditing\Auditable as AuditableTrait;
use OwenIt\Auditing\Contracts\Auditable;

/**
 * App\Models\TemuSkuMap
 *
 * @property int $id
 * @property int $user_id 用户id
 * @property array $skus sku列表
 * @property string $cw_custom_code 货主code
 * @property string $cw_access_token 货主token
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property Carbon|null $deleted_at
 * @property-read User $user
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\Audit[] $audits
 * @property-read int|null $audits_count
 */
class TemuSkuMap extends Model implements Auditable
{
    use AuditableTrait;
    use SoftDeletes;

    protected $fillable = [
        'user_id',           // 用户id
        'skus',              // sku列表
        'cw_custom_code',   // 货主code
        'cw_access_token'   // 货主token
    ];

    protected $casts = [
        'skus' => 'array',
    ];



    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
