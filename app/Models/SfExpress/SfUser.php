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
 * @property string|null $transaction_id        交易账号
 * @property string|null $company_code          公司代码
 * @property string|null $vendor_code           客户代码
 * @property string|null $vendor_name           客户名称
 * @property string|null $vendor_name_inherited 客户名称(继承)
 * @property string|null $attention_to          收件人
 * @property string|null $phone_num             电话号码
 * @property string|null $address1              地址1
 * @property string|null $address2              地址2
 * @property string|null $address3              地址3
 * @property string|null $zip_code              邮编
 * @property string|null $fax_num               传真号码
 * @property string|null $email_address         电子邮箱
 * @property string|null $country               国家
 * @property string|null $province              省份
 * @property string|null $city                  城市
 * @property string|null $area                  区域
 * @property bool        $active                是否启用
 * @property string|null $user_def1             自定义项1
 * @property string|null $user_def2             自定义项2
 * @property string|null $user_def3             自定义项3
 * @property string|null $user_def4             自定义项4
 * @property string|null $user_def5             自定义项5
 * @property string|null $user_def6             自定义项6
 * @property string|null $user_def7             自定义项7
 * @property string|null $user_def8             自定义项8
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
