<?php

namespace App\Models\SfExpress;

use App\Traits\HasSnowflakePrimary;
use App\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use OwenIt\Auditing\Auditable as AuditableTrait;
use OwenIt\Auditing\Contracts\Auditable;

class SfUser extends Model implements Auditable
{
    use AuditableTrait;
    use SoftDeletes;
    use HasSnowflakePrimary;

    protected $fillable = [
        'user_id',
        'transaction_id',
        'company_code',
        'vendor_code',
        'vendor_name',
        'vendor_name_inherited',
        'attention_to',
        'phone_num',
        'address1',
        'address2',
        'address3',
        'zip_code',
        'fax_num',
        'email_address',
        'country',
        'province',
        'city',
        'area',
        'active',
        'user_def1',
        'user_def2',
        'user_def3',
        'user_def4',
        'user_def5',
        'user_def6',
        'user_def7',
        'user_def8'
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
