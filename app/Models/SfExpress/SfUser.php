<?php

namespace App\Models\SfExpress;

use App\Traits\HasSnowflakePrimary;
use App\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;
use OwenIt\Auditing\Auditable as AuditableTrait;
use OwenIt\Auditing\Contracts\Auditable;

/**
 * Class SfUser
 *
 * @package App\Models\SfExpress
 * @property int         $id
 * @property int|null    $user_id               关联用户id
 * @property array|null $warehouse_code        顺丰仓库代码
 * @property string|null $company_code          顺丰货主代码
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property Carbon|null $deleted_at
 */
class SfUser extends Model implements Auditable
{
    use AuditableTrait;
    use SoftDeletes;
    use HasSnowflakePrimary;

    protected $fillable = [
        'user_id',
        'company_code',
        'warehouse_code',
    ];

    protected $casts = [
        'warehouse_code' => 'array',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id', 'id');
    }

    public function sfCommodities(): HasMany
    {
        return $this->hasMany(SfCommodity::class, 'sf_user_id', 'id');
    }
}
